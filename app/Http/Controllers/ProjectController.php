<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\Offer;
use App\Models\Project;
use App\Models\ProjectProtocol;
use App\Models\ProjectWorkOrder;
use App\Models\Task;
use App\Models\User;
use App\Services\AuditorAccessService;
use App\Services\OfferRequirementImportService;
use App\Services\ProjectScheduleDelayService;
use App\Services\WorkspaceDocumentSharing;
use App\Support\ListSearch;
use App\Support\TableSort;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProjectController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $projectPrefill = [];
        if ($request->filled('from_offer')) {
            abort_unless(app(AuditorAccessService::class)->hasFullAccess($user) && $user->can('projects.create') && CompanySettings::moduleIsEnabled('offers'), 403);
            $request->validate(['from_offer' => ['required', 'integer']]);
            $sourceOffer = Offer::findOrFail($request->integer('from_offer'));
            $this->authorize('view', $sourceOffer);
            abort_unless($sourceOffer->status === 'wygrana' && ! $sourceOffer->is_template, 422);
            $projectPrefill = [
                'name' => $sourceOffer->offer_title,
                'company_id' => $sourceOffer->company_id,
                'contract_value' => $this->canViewProjectFinances($user) && $user->can('viewPrices', $sourceOffer) ? $sourceOffer->kwota_netto : 0,
            ];
        }
        $query = Project::with(['company', 'manager', 'members'])
            ->withCount([
                'tasks',
                'requirements',
                'tasks as overdue_tasks_count' => fn ($tasks) => $tasks->overdue(),
            ])
            ->orderByDesc('created_at');

        if (! app(AuditorAccessService::class)->hasFullViewAccess($user)) {
            $query->where(fn ($q) => $q->where('manager_id', $user->id)
                ->orWhereHas('members', fn ($members) => $members->whereKey($user->id)));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        ListSearch::apply($query, $request, ['number', 'name'], ['company' => ['name', 'nip'], 'manager' => ['name']]);
        $completedQuery = (clone $query)->where('status', 'completed')->withCount('members');
        $sortColumns = [
            'number' => 'number', 'name' => 'name', 'team' => 'members_count', 'date' => 'start_date',
            'company' => Company::select('name')->whereColumn('companies.id', 'projects.company_id')->limit(1),
            'manager' => User::select('name')->whereColumn('users.id', 'projects.manager_id')->limit(1),
        ];
        if ($this->canViewProjectFinances($user)) {
            $sortColumns['amount'] = 'contract_value';
        }
        $sortColumns['status'] = DB::raw("CASE status WHEN 'active' THEN 'Aktywny' WHEN 'cancelled' THEN 'Anulowany' WHEN 'planned' THEN 'Planowany' WHEN 'on_hold' THEN 'Wstrzymany' WHEN 'completed' THEN 'Zakończony' ELSE status END");
        $sortColumns['end'] = 'end_date';
        TableSort::apply($completedQuery, $request, $sortColumns, 'completed');
        $activeQuery = (clone $query)->where('status', '!=', 'completed')->withCount('members');
        TableSort::apply($activeQuery, $request, $sortColumns, 'active');

        return view('projects.index', [
            'projects' => $activeQuery->paginate(20)->withQueryString(),
            'completedProjects' => $completedQuery->paginate(20, ['*'], 'completed_page')->withQueryString(),
            'companies' => Company::clients()->active()->orderBy('name')->get(),
            'users' => $this->staffUsers(),
            'memberUsers' => $this->memberUsers(),
            'canViewFinances' => $this->canViewProjectFinances($user),
            'projectPrefill' => $projectPrefill,
            'sourceOffer' => $sourceOffer ?? null,
            'canImportOfferRequirements' => isset($sourceOffer) && app(OfferRequirementImportService::class)->canImport($user) && $user->can('viewPrices', $sourceOffer),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(app(AuditorAccessService::class)->hasFullAccess($request->user()), 403);
        $source = $request->validate([
            'from_offer' => ['nullable', 'integer'],
            'copy_offer_requirements' => ['required_with:from_offer', 'nullable', Rule::in(['yes', 'no'])],
        ]);
        $sourceOffer = null;
        if (! empty($source['from_offer'])) {
            abort_unless(CompanySettings::moduleIsEnabled('offers'), 403);
            $sourceOffer = Offer::findOrFail($source['from_offer']);
            $this->authorize('view', $sourceOffer);
            abort_unless($sourceOffer->status === 'wygrana' && ! $sourceOffer->is_template, 422);
            if (($source['copy_offer_requirements'] ?? null) === 'yes') {
                abort_unless(app(OfferRequirementImportService::class)->canImport($request->user()), 403);
                $this->authorize('viewPrices', $sourceOffer);
            }
        }
        $this->prepareNewProjectNumber($request);
        $data = $this->validateProject($request);
        $members = $data['member_ids'] ?? [];
        unset($data['member_ids']);
        $data['created_by'] = $request->user()->id;

        $project = DB::transaction(function () use ($data, $members) {
            $project = Project::create($data);
            $project->members()->sync(array_unique(array_filter([...$members, $project->manager_id])));

            return $project;
        });
        if ($sourceOffer && ($source['copy_offer_requirements'] ?? null) === 'yes') {
            return redirect()->route('projects.requirements.from-offer', [$project, 'offer_id' => $sourceOffer->id])
                ->with('success', 'Projekt został utworzony. Sprawdź pozycje oferty i zatwierdź pobranie materiałów i usług.');
        }

        return redirect()->route('projects.show', $project)->with('success', 'Projekt został utworzony.');
    }

    public function show(Project $project): View
    {
        $this->authorize('view', $project);
        $user = request()->user();
        $fullAccess = app(AuditorAccessService::class)->hasFullAccess($user);
        $canViewSchedule = $fullAccess || $user->canAny(['projects.schedule.view', 'projects.schedule.manage']);
        $canManageSchedule = $fullAccess || $user->can('projects.schedule.manage');
        if ($canViewSchedule) {
            app(ProjectScheduleDelayService::class)->syncProject($project->id);
        }
        $canViewFinances = $fullAccess || $user->canAny(['projects.finances.view', 'projects.finances.manage']);
        $canViewRequirements = $fullAccess || $user->canAny(['projects.requirements.view', 'projects.requirements.manage']);
        // Price permissions are deliberately independent from operational full access.
        // This prevents a broad role from bypassing a disabled material/service price checkbox.
        $canViewMaterialPrices = $user->hasRole('superadmin') || $user->can('projects.requirements.material_prices.view');
        $canViewServicePrices = $user->hasRole('superadmin') || $user->can('projects.requirements.service_prices.view');
        $canViewDocuments = true;
        $canViewProtocols = $fullAccess || $user->canAny(['projects.protocols.view', 'projects.protocols.manage']);
        $canViewWorkOrders = $fullAccess || $user->canAny(['projects.work_orders.view', 'projects.work_orders.manage']);
        $canManageWorkOrders = ! $user->hasFullReadOnlyAccess() && ($fullAccess || $user->can('projects.work_orders.manage'));
        $canManageProtocols = $fullAccess || $user->can('projects.protocols.manage');
        $project->load([
            'company', 'manager', 'members', 'tasks.assignedUser', 'tasks.dependency', 'tasks.participants',
            'financialEntries.financeGroup', 'financialEntries.supplierCompany', 'financialEntries.projectRequirement', 'financeGroups.entries',
            'requirements.responsible', 'requirements.supplierCompany', 'documents.uploader',
            'documentFolders.documents.uploader', 'documentFolders.shares',
        ]);
        $documentSharing = app(WorkspaceDocumentSharing::class);
        $documentNormalAccess = $documentSharing->normalAccess($user, $project);
        $documentShareCandidates = $documentSharing->hasSharingPermission($user) ? $documentSharing->candidates($project) : collect();
        $documentSharing->prepare($project, $user);

        $timelineItems = $canViewSchedule ? $project->tasks->filter(fn ($task) => $task->start_date && $task->due_date)->map(fn ($task) => [
            'kind' => $task->is_milestone ? 'milestone' : 'task', 'id' => 'task-'.$task->id, 'db_id' => $task->id, 'name' => $task->title,
            'start' => $task->start_date->format('Y-m-d'), 'end' => $task->due_date->format('Y-m-d'),
            'progress' => $task->progress, 'color' => '#7C3AED',
            ...$task->scheduleDelayPayload(),
            'assignee' => $task->assignedUser?->name,
            'schedule_cost' => $task->schedule_cost,
            'participant_ids' => $task->participants->pluck('id')->all(),
            'participant_names' => $task->participants->pluck('name')->all(),
            'description' => $task->description,
            'priority' => $task->priority,
            'status' => $task->status,
            'is_milestone' => $task->is_milestone,
            'assigned_to' => $task->assigned_to,
            'dependencies' => $task->depends_on_task_id ? 'task-'.$task->depends_on_task_id : '',
            'update_url' => route('projects.tasks.update', [$project, $task]),
            'delete_url' => route('projects.tasks.destroy', [$project, $task]),
            'position' => $task->project_position,
        ])->values() : collect();

        return view('projects.show', [
            'project' => $project,
            'users' => $this->staffUsers(),
            'memberUsers' => $this->memberUsers(),
            'companies' => Company::clients()->active()->orderBy('name')->get(),
            'suppliers' => Company::suppliers()->active()->orderBy('name')->get(),
            'timelineItems' => $timelineItems,
            'canViewSchedule' => $canViewSchedule,
            'canManageSchedule' => $canManageSchedule,
            'canViewFinances' => $canViewFinances,
            'canViewRequirements' => $canViewRequirements,
            'canViewMaterialPrices' => $canViewMaterialPrices,
            'canViewServicePrices' => $canViewServicePrices,
            'canViewDocuments' => $canViewDocuments,
            'documentNormalAccess' => $documentNormalAccess,
            'documentShareCandidates' => $documentShareCandidates,
            'canViewWorkOrders' => $canViewWorkOrders, 'canManageWorkOrders' => $canManageWorkOrders,
            'workOrders' => $canViewWorkOrders ? ProjectWorkOrder::where('project_id', $project->id)->latest()->get() : collect(),
            'canViewProtocols' => $canViewProtocols,
            'canManageProtocols' => $canManageProtocols,
            'protocols' => $canViewProtocols ? ProjectProtocol::where('project_id', $project->id)->latest()->get(['id', 'project_id', 'number', 'title', 'acceptance_date', 'supplier_snapshot', 'client_snapshot', 'direction', 'kind', 'outcome', 'invoice_decision', 'items', 'items_mode', 'revision', 'created_at']) : collect(),
            'canCopyProject' => $fullAccess && $user->can('projects.create'),
        ]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('update', $project);
        $data = $this->validateProject($request, $project, 'projectEdit');
        $members = $data['member_ids'] ?? [];
        unset($data['member_ids']);
        $companyChanged = (int) $project->company_id !== (int) ($data['company_id'] ?? 0);
        $project->update($data);
        $project->members()->sync(array_unique(array_filter([...$members, $project->manager_id])));
        if ($companyChanged) {
            $project->tasks()->get()->each->update(['company_id' => $project->company_id]);
        }

        return redirect()->route('projects.show', $project)->with('success', 'Dane projektu zostały zapisane.');
    }

    public function copy(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('view', $project);
        abort_unless(app(AuditorAccessService::class)->hasFullAccess($request->user()), 403);

        $this->prepareNewProjectNumber($request, 'projectCopy');

        $data = $request->validateWithBag('projectCopy', [
            'number' => ['required', 'string', 'max:100', Rule::unique('projects', 'number')],
            'name' => ['required', 'string', 'max:255'],
        ]);

        $copy = DB::transaction(function () use ($data, $project, $request): Project {
            $project->load(['members', 'tasks.participants', 'requirements']);

            $copy = $project->replicate(['public_gantt_token']);
            $copy->fill([
                'number' => $data['number'],
                'name' => $data['name'],
                'status' => 'planned',
                'created_by' => $request->user()->id,
                'public_gantt_token' => null,
            ]);
            $copy->save();
            $copy->members()->sync($project->members->pluck('id')->push($copy->manager_id)->filter()->unique()->all());

            $taskIds = [];
            foreach ($project->tasks as $task) {
                $taskCopy = $task->replicate(['depends_on_task_id', 'deleted_by']);
                $taskCopy->fill([
                    'project_id' => $copy->id,
                    'company_id' => $copy->company_id,
                    'created_by' => $request->user()->id,
                    'depends_on_task_id' => null,
                    'status' => 'todo',
                    'progress' => 0,
                    'deleted_by' => null,
                ]);
                $taskCopy->save();
                $taskCopy->participants()->sync($task->participants->modelKeys());
                $taskIds[$task->id] = $taskCopy->id;
            }

            foreach ($project->tasks as $task) {
                if ($task->depends_on_task_id && isset($taskIds[$task->depends_on_task_id])) {
                    Task::whereKey($taskIds[$task->id])->update(['depends_on_task_id' => $taskIds[$task->depends_on_task_id]]);
                }
            }

            foreach ($project->requirements as $requirement) {
                $requirementCopy = $requirement->replicate();
                $requirementCopy->fill([
                    'project_id' => $copy->id,
                    'status' => 'planned',
                    'created_by' => $request->user()->id,
                ]);
                $requirementCopy->save();
            }

            return $copy;
        });

        return redirect()->route('projects.show', $copy)
            ->with('success', 'Projekt został skopiowany. Dokumenty i finanse nie zostały przeniesione.');
    }

    public function destroy(Project $project): RedirectResponse
    {
        $this->authorize('delete', $project);
        $project->delete();

        return redirect()->route('projects.index')->with('success', 'Projekt został usunięty z listy. Powiązane dane i pliki zachowano — nie zostały trwale skasowane.');
    }

    private function validateProject(Request $request, ?Project $project = null, ?string $errorBag = null): array
    {
        $rules = [
            'number' => ['required', 'string', 'max:100', Rule::unique('projects', 'number')->ignore($project?->id)],
            'name' => ['required', 'string', 'max:255'],
            'company_id' => [
                'nullable', 'integer',
                Rule::exists('companies', 'id')->where(fn ($query) => $query
                    ->where('company_type', 'client')
                    ->whereNull('archived_at')),
            ],
            'manager_id' => ['required', 'exists:users,id'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['integer', Rule::exists('users', 'id')->whereNull('deleted_at'), function ($attribute, $value, $fail) use ($request, $project) {
                $member = User::find($value);
                if (! $member?->hasAnyRole(['client_admin', 'client_user'])) {
                    return;
                }
                if (! $member->companies()->clients()->active()->whereKey($request->input('company_id'))->exists()) {
                    $fail('Użytkownik klienta musi należeć do firmy wskazanej w projekcie.');
                }
                if (! app(AuditorAccessService::class)->hasFullAccess($request->user())
                    && ! $project?->members()->whereKey($value)->exists()) {
                    $fail('Tylko administrator może przydzielić klienta do projektu.');
                }
            }],
            'status' => ['required', 'in:planned,active,on_hold,completed,cancelled'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'contract_value' => [$this->canViewProjectFinances($request->user()) ? 'required' : 'nullable', 'numeric', 'min:0'],
            'description' => ['nullable', 'string'],
        ];

        $data = $errorBag
            ? $request->validateWithBag($errorBag, $rules)
            : $request->validate($rules);

        if (! $this->canViewProjectFinances($request->user())) {
            $data['contract_value'] = $project?->contract_value ?? 0;
        }

        return $data;
    }

    private function prepareNewProjectNumber(Request $request, string $errorBag = 'default'): void
    {
        // Existing integrations may still submit a complete number. New forms use explicit components.
        if (! $request->hasAny(['number_date', 'number_sequence'])) {
            return;
        }

        $sequence = $request->input('number_sequence');
        if (is_string($sequence) && preg_match('/^[0-9]{1,7}$/D', $sequence)) {
            $request->merge(['number_sequence' => (int) $sequence]);
        }

        $parts = $request->validateWithBag($errorBag, [
            'number_date' => ['required', 'date_format:Y-m-d'],
            'number_sequence' => ['required', 'integer', 'min:1', 'max:9999999'],
        ]);
        $request->merge(['number' => Project::numberPrefix().str_replace('-', '', $parts['number_date']).'_'.str_pad((string) (int) $parts['number_sequence'], 3, '0', STR_PAD_LEFT)]);
    }

    private function canViewProjectFinances(User $user): bool
    {
        return app(AuditorAccessService::class)->hasFullAccess($user)
            || $user->canAny(['projects.finances.view', 'projects.finances.manage']);
    }

    private function staffUsers()
    {
        return User::whereHas('roles', fn ($query) => $query->whereNotIn('name', ['client_admin', 'client_user']))
            ->orderBy('name')->get();
    }

    private function memberUsers()
    {
        return User::with(['roles', 'companies'])->orderBy('name')->get();
    }
}
