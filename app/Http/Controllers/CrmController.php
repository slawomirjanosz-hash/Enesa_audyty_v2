<?php

namespace App\Http\Controllers;

use App\Models\Audit;
use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\CrmActivity;
use App\Models\CrmOpportunity;
use App\Models\ImportantContact;
use App\Models\Offer;
use App\Models\Task;
use App\Models\User;
use App\Services\AuditorAccessService;
use App\Services\CrmActivityLogger;
use App\Services\CrmTaskCreator;
use App\Services\GoogleCalendarTaskService;
use App\Services\OfferCrmStageSynchronizer;
use App\Services\PersonalBoardService;
use App\Services\TaskAccessService;
use App\Services\TaskCompletionService;
use App\Services\TaskParticipantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CrmController extends Controller
{
    public function __construct(private readonly OfferCrmStageSynchronizer $crmStageSynchronizer) {}

    public function index(): View
    {
        $access = app(AuditorAccessService::class);
        $authUser = auth()->user();
        $auditsEnabled = CompanySettings::moduleIsEnabled('audits');
        $canManageCrm = $access->hasFullAccess($authUser);
        $canManageTeamTasks = $canManageCrm || $authUser->can('crm.tasks.team.manage');
        $canManageOwnTasks = $canManageTeamTasks || $authUser->can('crm.tasks.own.manage');
        $canViewTeamTasks = $canManageTeamTasks;
        $canViewCrmData = $canManageCrm || $authUser->can('crm.view');
        $canManageContacts = $canManageCrm || $authUser->can('crm.companies.manage');
        $availableTabs = $canViewCrmData ? ['companies', 'pipeline', 'suppliers', 'contacts', 'archive'] : [];
        if ($canManageOwnTasks) {
            $availableTabs[] = 'tasks';
        }
        if ($canManageOwnTasks) {
            $availableTabs[] = 'trash';
        }
        if ($auditsEnabled) {
            $availableTabs[] = 'audits';
        }
        $currentTab = in_array(request('tab'), $availableTabs, true)
            ? request('tab')
            : ($canManageOwnTasks ? 'tasks' : 'companies');

        $companyQuery = Company::clients()
            ->where('status', '!=', 'archived')
            ->orderBy('name');
        if ($currentTab === 'companies') {
            $companyQuery->withCount(['audits', 'offers' => fn ($offers) => $access->scopeByCompanyAccess($offers, $authUser, 'can_view_offers')]);
        }
        $companies = $access->scopeByCompanyAccess($companyQuery, $authUser, 'can_view_dashboard', 'id')->get();

        $suppliers = $currentTab === 'suppliers' ? $access->scopeByCompanyAccess(Company::suppliers()
            ->withCount(['supplierRequirements', 'supplierFinancialEntries'])
            ->with(['supplierRequirements.project', 'supplierFinancialEntries.project'])
            ->where('status', '!=', 'archived')
            ->orderBy('name'), $authUser, 'can_view_dashboard', 'id')
            ->get() : collect();

        $importantContacts = $currentTab === 'contacts'
            ? ImportantContact::with('creator')->orderBy('last_name')->orderBy('first_name')->get()
            : collect();

        $opportunitiesQuery = CrmOpportunity::query()->whereNull('deleted_at')->orderByDesc('created_at');
        if (! $access->isDelegatedAuditor($authUser)) {
            $opportunitiesQuery = $access->scopeByCompanyAccess($opportunitiesQuery, $authUser, 'can_view_dashboard');
        }
        if ($access->isDelegatedAuditor($authUser) || request()->boolean('related_to_me')) {
            $opportunitiesQuery->where(function ($query) use ($authUser): void {
                $query->where('assigned_to', $authUser->id)
                    ->orWhere('created_by', $authUser->id)
                    ->orWhereHas('relatedUsers', fn ($users) => $users->whereKey($authUser->id));
            });
        }
        $opportunities = $currentTab === 'pipeline'
            ? (clone $opportunitiesQuery)->with([
                'company', 'assignedUser', 'relatedUsers',
                'offers' => fn ($offers) => $access->scopeByCompanyAccess($offers, $authUser, 'can_view_offers'),
                'tasks' => fn ($tasks) => app(TaskAccessService::class)->scopeWithArchiveVisibility($tasks->crm()->withTrashed(), $authUser)->with('assignedUser'),
                'activities' => fn ($activities) => $activities->where('type', 'lead_action')
                    ->where(fn ($query) => $query->whereNull('offer_id')
                        ->orWhereHas('offer', fn ($offers) => $access->scopeByCompanyAccess($offers, $authUser, 'can_view_offers')))
                    ->with(['performedBy', 'user'])->orderByDesc('occurred_on')->orderByDesc('id'),
            ])->get()
            : collect();

        $taskOpportunities = in_array($currentTab, ['tasks', 'pipeline'], true)
            ? (clone $opportunitiesQuery)->with('company')->get()
            : collect();

        $unlinkedOffers = $currentTab === 'pipeline' ? $access->scopeByCompanyAccess(
            Offer::query()->select(['id', 'company_id', 'offer_number', 'offer_full_number', 'offer_slug', 'offer_title'])
                ->where('is_template', false)->whereNull('crm_opportunity_id')->orderByDesc('created_at')->orderByDesc('id'),
            $authUser,
            'can_view_offers'
        )->get() : collect();

        $tasks = $currentTab === 'tasks' && $canManageTeamTasks ? app(PersonalBoardService::class)->crm($authUser)->with(['participants', 'assignedUser', 'company', 'offer', 'crmOpportunity'])
            ->crmDefaultOrder()
            ->get() : collect();

        $myTasks = $currentTab === 'tasks' && $canManageOwnTasks ? app(PersonalBoardService::class)->crm($authUser)->forUser(auth()->id())
            ->with(['participants', 'assignedUser', 'company', 'offer', 'crmOpportunity'])->crmDefaultOrder()
            ->get() : collect();

        $trashTasksQuery = app(TaskAccessService::class)->scopeArchive(app(PersonalBoardService::class)->crm($authUser)->onlyTrashed(), $authUser);
        $trashTasksCount = $canManageOwnTasks ? (clone $trashTasksQuery)->count() : 0;
        $trashTasks = $currentTab === 'trash' && $canManageOwnTasks
            ? $trashTasksQuery->with(['participants', 'assignedUser', 'company', 'deletedBy'])
                ->orderByDesc('deleted_at')
                ->get()
            : collect();
        $trashTaskSummary = $trashTasks
            ->groupBy(fn (Task $task) => $task->assignedUser?->name ?? 'Nieprzypisane')
            ->map->count()
            ->sortDesc();

        $audits = $auditsEnabled && $currentTab === 'audits'
            ? $access->scopeByCompanyAccess(Audit::with('company')->orderByDesc('created_at'), $authUser, 'can_view_audits')->get()
            : collect();

        $users = ($canManageTeamTasks || $authUser->can('crm.leads.manage'))
            ? User::query()->where('is_active', true)
                ->whereHas('roles', fn ($roles) => $roles->whereNotIn('name', ['client_admin', 'client_user']))
                ->orderBy('name')->get()
            : User::query()->whereKey($authUser->id)->get();

        $stats = [
            'active_companies' => $companies->count(),
            'active_suppliers' => $access->scopeByCompanyAccess(
                Company::suppliers()->where('status', '!=', 'archived'),
                $authUser,
                'can_view_dashboard',
                'id'
            )->count(),
            'dashboard_companies' => $companies->where('show_in_dashboard', true)->count(),
            'active_opps' => (clone $opportunitiesQuery)->whereNotIn('stage', ['won', 'lost', 'rejected'])->count(),
            'open_tasks' => $canManageOwnTasks
                ? Task::crm()->where('status', '!=', 'done')
                    ->when(! $canManageTeamTasks, fn ($tasks) => $tasks->forUser($authUser->id))
                    ->count()
                : 0,
            'active_audits' => $auditsEnabled
                ? $access->scopeByCompanyAccess(Audit::where('status', 'in_progress'), $authUser, 'can_view_audits')->count()
                : 0,
            'important_contacts' => ImportantContact::count(),
        ];

        $archivedCompanies = $currentTab === 'archive' ? Company::with(['audits', 'offers' => fn ($offers) => $access->scopeByCompanyAccess($offers, $authUser, 'can_view_offers')])
            ->whereNotNull('archived_at')
            ->orderBy('name')
            ->get() : collect();

        // Orphaned user-company assignments (assigned to archived/deleted companies)
        $orphanedAssignments = $currentTab === 'archive' ? DB::table('company_user')
            ->leftJoin('companies', 'company_user.company_id', '=', 'companies.id')
            ->leftJoin('users', 'company_user.user_id', '=', 'users.id')
            ->where(function ($q) {
                $q->whereNull('companies.id')  // Company doesn't exist (hard deleted)
                    ->orWhereNotNull('companies.archived_at');  // Or company is archived
            })
            ->whereNull('company_user.deleted_at')  // And assignment is not soft-deleted
            ->select(
                'company_user.id',
                'company_user.user_id',
                'company_user.company_id',
                'users.name as user_name',
                'users.email as user_email',
                'companies.name as company_name',
                'companies.archived_at'
            )
            ->orderBy('users.name')
            ->get() : collect();

        return view('crm.index', compact(
            'companies', 'suppliers', 'importantContacts', 'opportunities', 'taskOpportunities', 'unlinkedOffers', 'canManageCrm', 'canManageContacts', 'canManageOwnTasks', 'canManageTeamTasks', 'canViewTeamTasks', 'canViewCrmData', 'tasks', 'myTasks', 'trashTasks', 'trashTasksCount', 'trashTaskSummary', 'audits', 'users', 'stats', 'archivedCompanies', 'orphanedAssignments', 'currentTab', 'auditsEnabled'
        ));
    }

    public function toggleDashboard(Request $request, Company $company): JsonResponse
    {
        $this->authorize('update', $company);
        $company->update(['show_in_dashboard' => ! $company->show_in_dashboard]);

        return response()->json(['show_in_dashboard' => $company->show_in_dashboard]);
    }

    public function archiveCompany(Company $company): RedirectResponse
    {
        $this->authorize('update', $company);
        $company->update(['status' => 'archived', 'show_in_dashboard' => false, 'archived_at' => now()]);

        return redirect()->route('crm.index')->with('success', 'Firma została zarchiwizowana.');
    }

    public function restoreCompany(Company $company): RedirectResponse
    {
        $this->authorize('update', $company);
        $company->update(['status' => 'active', 'archived_at' => null]);

        return redirect()->route('crm.index')->with('success', 'Firma została przywrócona.');
    }

    public function destroyCompany(Company $company): RedirectResponse
    {
        $this->authorize('delete', $company);
        if ($company->offers()->exists() || $company->audits()->exists()) {
            return redirect()->route('crm.index')->with('error', 'Nie można usunąć firmy która ma oferty lub audyty.');
        }
        $company->delete();

        return redirect()->route('crm.index')->with('success', 'Firma została usunięta.');
    }

    public function storeOpportunity(Request $request): RedirectResponse
    {
        abort_unless(app(AuditorAccessService::class)->hasFullAccess($request->user()), 403);
        $action = $this->validatedLeadAction($request);
        $data = $request->validateWithBag('leadCreate', [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'company_id' => ['nullable', 'exists:companies,id'],
            'assigned_to' => ['nullable', 'exists:users,id'],
            'stage' => ['required', 'in:new_lead,contact,offer,negotiation,realization,won,lost,rejected'],
            'value' => ['nullable', 'numeric', 'min:0'],
            'expected_close_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'company_context_id' => ['nullable', 'integer', 'exists:companies,id'],
            'related_users' => ['nullable', 'array'],
            'related_users.*' => ['integer', 'exists:users,id'],
        ]);

        $companyContextId = $data['company_context_id'] ?? null;
        $relatedUsers = $data['related_users'] ?? [];
        unset($data['company_context_id']);
        unset($data['related_users']);
        $opportunity = DB::transaction(function () use ($data, $relatedUsers, $action) {
            $opportunity = CrmOpportunity::create(array_merge($data, ['created_by' => auth()->id()]));
            $opportunity->relatedUsers()->sync($relatedUsers);
            app(CrmActivityLogger::class)->leadCreated($opportunity);
            $this->createLeadAction($opportunity, $action);

            return $opportunity;
        });

        if ($companyContextId && (int) $companyContextId === (int) $opportunity->company_id) {
            return redirect()->to(route('companies.show', $opportunity->company_id).'#crm')
                ->with('success', 'Lead został dodany do klienta.');
        }

        return redirect()->route('crm.index', ['tab' => 'pipeline'])->with('success', 'Szansa została dodana.');
    }

    public function updateOpportunityStage(Request $request, CrmOpportunity $opportunity): JsonResponse
    {
        $this->authorize('update', $opportunity);
        $data = $request->validate([
            'stage' => ['required', 'in:new_lead,contact,offer,negotiation,realization,won,lost,rejected'],
        ]);
        $previousStage = $opportunity->stage;
        $opportunity->update($data);
        if ($previousStage !== $opportunity->stage) {
            app(CrmActivityLogger::class)->leadStageChanged($opportunity, $previousStage, $opportunity->stage);
        }

        return response()->json(['stage' => $opportunity->stage]);
    }

    public function storeTask(Request $request): RedirectResponse
    {
        $task = app(CrmTaskCreator::class)->create($request);
        if ($request->boolean('return_to_board')) {
            return redirect()->route('board.mine')->with('success', 'Zadanie zostało dodane.');
        }
        $companyContextId = $request->integer('company_context_id');

        if ($companyContextId && (int) $companyContextId === (int) $task->company_id) {
            return redirect()->to(route('companies.show', $companyContextId).'#crm')
                ->with('success', 'Zadanie zostało dodane do klienta.');
        }

        return redirect()->route('crm.index', ['tab' => 'tasks'])->with('success', 'Zadanie zostało dodane.');
    }

    public function updateTask(Request $request, Task $task): RedirectResponse
    {
        abort_if($task->project_id !== null || $task->audit_id !== null, 404);
        $this->authorize('update', $task);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'assigned_to' => ['nullable', 'exists:users,id'],
            'company_id' => ['nullable', 'exists:companies,id'],
            'crm_opportunity_id' => ['nullable', 'exists:crm_opportunities,id'],
            'status' => ['required', 'in:todo,in_progress,done'],
            'priority' => ['required', 'in:low,medium,high'],
            'due_date' => ['nullable', 'date'],
            'scheduled_time' => ['nullable', 'date_format:H:i'],
            'company_context_id' => ['nullable', 'integer', 'exists:companies,id'],
            'google_calendar_sync' => ['sometimes', 'boolean'],
            'participants_present' => ['sometimes', 'accepted'],
            'participants' => ['sometimes', 'array', 'max:100'],
            'participants.*' => ['integer', 'distinct'],
            'revision' => [Rule::requiredIf($request->has('participants_present') || $request->has('participants')), 'integer', 'min:1'],
        ]);

        $participants = array_key_exists('participants_present', $data) || array_key_exists('participants', $data)
            ? ($data['participants'] ?? []) : null;
        $revision = $data['revision'] ?? null;
        unset($data['participants_present'], $data['participants'], $data['revision']);
        $companyContextId = $data['company_context_id'] ?? null;
        unset($data['company_context_id']);
        $googleSync = (bool) ($data['google_calendar_sync'] ?? false);
        unset($data['google_calendar_sync']);

        if (! empty($data['crm_opportunity_id'])) {
            $leadBelongsToCompany = CrmOpportunity::query()
                ->whereKey($data['crm_opportunity_id'])
                ->where('company_id', $data['company_id'] ?? null)
                ->exists();

            if (! $leadBelongsToCompany) {
                return back()->withErrors([
                    'crm_opportunity_id' => 'Wybrany lead nie należy do wskazanego klienta.',
                ])->withInput();
            }
        }

        DB::transaction(function () use ($task, $data, $request, $googleSync, $participants, $revision) {
            $locked = app(PersonalBoardService::class)->crm($request->user())->lockForUpdate()->findOrFail($task->id);
            $this->authorize('update', $locked);
            abort_if($revision !== null && (int) $locked->board_revision !== (int) $revision, 409, 'Zadanie zmieniło się. Odśwież listę i otwórz edycję ponownie.');
            app(TaskCompletionService::class)->apply($locked, $data, $request->user());
            if ($participants !== null) {
                app(TaskParticipantService::class)->sync($locked, $participants, $request->user());
            }
            $locked->save();
            app(GoogleCalendarTaskService::class)->assign($locked, $request->user(), $googleSync);
            $task->setRawAttributes($locked->getAttributes(), true);
        });

        if ($companyContextId && (int) $companyContextId === (int) $task->company_id) {
            return redirect()->to(route('companies.show', $companyContextId).'#crm')
                ->with('success', 'Zadanie zostało zaktualizowane.');
        }

        return redirect()->route('crm.index', ['tab' => 'tasks'])->with('success', 'Zadanie zostało zaktualizowane.');
    }

    public function destroyTask(Task $task): RedirectResponse
    {
        abort_if($task->project_id !== null || $task->audit_id !== null, 404);
        $this->authorize('archive', $task);
        DB::transaction(function () use ($task) {
            $task = app(PersonalBoardService::class)->crm(auth()->user())->lockForUpdate()->findOrFail($task->id);
            $this->authorize('archive', $task);
            $task->update(['deleted_by' => auth()->id()]);
            $task->delete();
        });

        return redirect()->route('crm.index', ['tab' => 'tasks'])->with('success', 'Zadanie zostało zarchiwizowane.');
    }

    public function restoreTask(Request $request, int $taskId): RedirectResponse
    {
        DB::transaction(function () use ($request, $taskId) {
            $task = app(TaskAccessService::class)->scopeArchive(app(PersonalBoardService::class)->crm($request->user())->onlyTrashed(), $request->user())->lockForUpdate()->findOrFail($taskId);
            $this->authorize('archive', $task);
            app(TaskCompletionService::class)->participantsChanged($task);
            $task->restore();
            $task->update(['deleted_by' => null]);
        });

        return redirect()->route('crm.index', ['tab' => 'trash'])
            ->with('success', 'Zadanie zostało przywrócone.');
    }

    public function updateTaskStatus(Request $request, Task $task): JsonResponse
    {
        abort_if($task->project_id !== null || $task->audit_id !== null, 404);
        $this->authorize('changeStatus', $task);
        $data = $request->validate([
            'status' => ['required', 'in:todo,in_progress,done'],
        ]);

        return DB::transaction(function () use ($task, $data, $request) {
            $task = app(PersonalBoardService::class)->crm($request->user())->lockForUpdate()->findOrFail($task->id);
            $this->authorize('changeStatus', $task);
            app(TaskCompletionService::class)->apply($task, $data, $request->user());
            $task->save();

            return response()->json(['status' => $task->status]);
        });
    }

    public function updateOpportunity(Request $request, CrmOpportunity $opportunity): RedirectResponse
    {
        $this->authorize('update', $opportunity);
        if (app(AuditorAccessService::class)->isDelegatedAuditor($request->user()) && ! app(AuditorAccessService::class)->hasFullAccess($request->user())) {
            abort_unless((int) $opportunity->assigned_to === $request->user()->id || (int) $opportunity->created_by === $request->user()->id || $opportunity->relatedUsers()->whereKey($request->user()->id)->exists(), 403);
        }
        $action = $this->validatedLeadAction($request);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'company_id' => ['nullable', 'exists:companies,id'],
            'assigned_to' => ['nullable', 'exists:users,id'],
            'stage' => ['required', 'in:new_lead,contact,offer,negotiation,realization,won,lost,rejected'],
            'value' => ['nullable', 'numeric', 'min:0'],
            'expected_close_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'related_users' => ['nullable', 'array'],
            'related_users.*' => ['integer', 'exists:users,id'],
            'company_context_id' => ['nullable', 'integer', 'exists:companies,id'],
        ]);

        $relatedUsers = $data['related_users'] ?? [];
        $companyContextId = $data['company_context_id'] ?? null;
        unset($data['related_users']);
        unset($data['company_context_id']);
        DB::transaction(function () use ($opportunity, $data, $relatedUsers, $action) {
            $previousStage = $opportunity->stage;
            $opportunity->update($data);
            $opportunity->relatedUsers()->sync($relatedUsers);
            if ($previousStage !== $opportunity->stage) {
                app(CrmActivityLogger::class)->leadStageChanged($opportunity, $previousStage, $opportunity->stage);
            }
            $this->createLeadAction($opportunity, $action);
        });

        if ($companyContextId && (int) $companyContextId === (int) $opportunity->company_id) {
            return redirect()->to(route('companies.show', $companyContextId).'#crm')
                ->with('success', 'Szansa została zaktualizowana.');
        }

        return redirect()->route('crm.index', ['tab' => 'pipeline'])->with('success', 'Szansa została zaktualizowana.');
    }

    public function storeOpportunityActivity(Request $request, CrmOpportunity $opportunity): JsonResponse
    {
        $this->authorize('update', $opportunity);
        if (app(AuditorAccessService::class)->isDelegatedAuditor($request->user()) && ! app(AuditorAccessService::class)->hasFullAccess($request->user())) {
            abort_unless((int) $opportunity->assigned_to === $request->user()->id || (int) $opportunity->created_by === $request->user()->id || $opportunity->relatedUsers()->whereKey($request->user()->id)->exists(), 403);
        }
        $request->validate(['action_description' => ['required', 'string', 'max:10000']]);
        $request->merge(['action_assigned_to' => $request->input('action_assigned_to') ?? $request->user()->id]);
        $activity = $this->createLeadAction($opportunity, $this->validatedLeadAction($request));
        if ($activity === null) {
            abort(422, 'Wpisz opis działania.');
        }
        $activity->load(['performedBy', 'user']);

        return response()->json(['activity' => [
            'id' => $activity->id,
            'description' => $activity->description,
            'date' => $activity->occurred_on?->format('d.m.Y'),
            'sort_date' => $activity->occurred_on?->format('Y-m-d'),
            'person' => $activity->performedBy?->name ?? 'Usunięty użytkownik',
            'recorder' => $activity->user?->name ?? 'System',
        ]], 201);
    }

    private function validatedLeadAction(Request $request): array
    {
        $data = $request->validate([
            'action_description' => ['nullable', 'required_with:action_due_date,action_assigned_to', 'string', 'max:10000'],
            'action_due_date' => ['nullable', 'required_with:action_description,action_assigned_to', 'date_format:Y-m-d'],
            'action_assigned_to' => ['nullable', 'required_with:action_description,action_due_date', 'integer', 'exists:users,id'],
        ]);
        if (! isset($data['action_description']) || $data['action_description'] === '') {
            return [];
        }
        abort_unless(User::whereKey($data['action_assigned_to'])->where('is_active', true)
            ->whereDoesntHave('roles', fn ($roles) => $roles->whereIn('name', ['client_admin', 'client_user']))->exists(), 422, 'Wybierz aktywnego pracownika.');

        return $data;
    }

    private function createLeadAction(CrmOpportunity $opportunity, array $action): ?CrmActivity
    {
        if ($action === []) {
            return null;
        }

        return CrmActivity::create([
            'type' => 'lead_action',
            'description' => $action['action_description'],
            'occurred_on' => $action['action_due_date'],
            'performed_by' => $action['action_assigned_to'],
            'user_id' => auth()->id(),
            'company_id' => $opportunity->company_id,
            'crm_opportunity_id' => $opportunity->id,
        ]);
    }

    public function duplicateOpportunity(Request $request, CrmOpportunity $opportunity): RedirectResponse
    {
        abort_unless(app(AuditorAccessService::class)->hasFullAccess($request->user()), 403);
        $this->authorize('update', $opportunity);

        $copy = $opportunity->replicate();
        $copy->title = 'Kopia — '.$opportunity->title;
        $copy->stage = 'new_lead';
        $copy->created_by = $request->user()->id;
        $copy->save();

        app(CrmActivityLogger::class)->leadCreated($copy);

        return redirect()->route('crm.index', ['tab' => 'pipeline'])
            ->with('success', 'Utworzono kopię szansy.');
    }

    public function attachOffer(Request $request, CrmOpportunity $opportunity): RedirectResponse
    {
        abort_unless(app(AuditorAccessService::class)->hasFullAccess($request->user()), 403);
        $this->authorize('update', $opportunity);

        $data = $request->validate([
            'offer_id' => ['required', 'exists:offers,id'],
        ]);

        $offer = Offer::findOrFail($data['offer_id']);
        $this->authorize('update', $offer);

        if (! $opportunity->company_id || $offer->is_template || $offer->company_id !== $opportunity->company_id) {
            return redirect()->route('crm.index', ['tab' => 'pipeline'])
                ->with('error', 'Można przypiąć tylko ofertę tej samej firmy.');
        }

        if ($offer->crm_opportunity_id && $offer->crm_opportunity_id !== $opportunity->id) {
            return redirect()->route('crm.index', ['tab' => 'pipeline'])
                ->with('error', 'Ta oferta jest już przypięta do innego leada.');
        }

        $offer->update(['crm_opportunity_id' => $opportunity->id]);
        app(CrmActivityLogger::class)->offerLinked($offer, $opportunity);
        $this->crmStageSynchronizer->synchronize($offer, $opportunity);

        return redirect()->route('crm.index', ['tab' => 'pipeline'])
            ->with('success', 'Oferta została przypięta do leada.');
    }

    public function destroyOpportunity(CrmOpportunity $opportunity): RedirectResponse
    {
        $this->authorize('delete', $opportunity);
        $opportunity->delete();

        return redirect()->route('crm.index', ['tab' => 'pipeline'])->with('success', 'Szansa została usunięta.');
    }

    public function detachOrphanedUser($assignmentId): RedirectResponse
    {
        abort_unless(app(AuditorAccessService::class)->hasFullAccess(request()->user()), 403);

        $assignment = DB::table('company_user')->find($assignmentId);

        if (! $assignment) {
            return redirect()->route('crm.index')->with('error', 'Powiązanie nie znalezione.');
        }

        // Soft-delete the assignment
        DB::table('company_user')
            ->where('id', $assignmentId)
            ->update(['deleted_at' => now()]);

        return redirect()->route('crm.index')->with('success', 'Powiązanie użytkownika zostało usunięte.');
    }
}
