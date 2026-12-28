<?php

namespace App\Http\Controllers;

use App\Exports\ProjectGanttExport;
use App\Models\Audit;
use App\Models\AuditSurvey;
use App\Models\AuditType;
use App\Models\Company;
use App\Models\Document;
use App\Models\EnergyPassport;
use App\Models\EnergyPassportTemplate;
use App\Models\IsoPresentation;
use App\Models\IsoSectionDocument;
use App\Models\IsoTrainingVideo;
use App\Models\Task;
use App\Models\User;
use App\Rules\SafeDocumentUpload;
use App\Services\AuditorAccessService;
use App\Services\DocumentImagePreview;
use App\Services\GoogleCalendarTaskService;
use App\Services\ProjectGanttImportService;
use App\Services\ProjectScheduleDelayService;
use App\Services\ScheduleUndoService;
use App\Services\TaskCompletionService;
use App\Services\WorkspaceDocumentSharing;
use App\Support\ListSearch;
use App\Support\TableSort;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AuditController extends Controller
{
    public function __construct(private readonly AuditorAccessService $access) {}

    public function index(Request $request): View
    {
        $request->validate(['status' => ['nullable', 'in:active,all,draft,in_progress,done,cancelled']]);
        $status = $request->input('status') ?: 'all';
        $query = Audit::query()->with(['company', 'manager'])
            ->withCount('members')->orderByDesc('created_at')->orderByDesc('id');
        $this->access->scopeByCompanyAccess($query, $request->user(), 'can_view_audits');
        if ($status === 'active') {
            $query->whereIn('status', ['draft', 'in_progress']);
        } elseif ($status !== 'all') {
            $query->where('status', $status);
        }
        ListSearch::apply($query, $request, ['number', 'title'], [
            'company' => ['name', 'nip'], 'manager' => ['name'],
        ]);

        $columns = [
            'number' => 'number', 'name' => 'title', 'team' => 'members_count', 'date' => 'start_date',
            'end' => 'end_date', 'status' => 'status', 'amount' => 'contract_value',
            'company' => Company::select('name')->whereColumn('companies.id', 'audits.company_id')->limit(1),
            'manager' => User::select('name')->whereColumn('users.id', 'audits.manager_id')->limit(1),
        ];
        $activeQuery = (clone $query)->where('status', '!=', 'done');
        $completedQuery = (clone $query)->where('status', 'done');
        TableSort::apply($activeQuery, $request, $columns, 'active');
        TableSort::apply($completedQuery, $request, $columns, 'completed');
        $canCreate = $this->canManage($request);
        $companies = Company::clients()->active()->orderBy('name');
        $this->access->scopeByCompanyAccess($companies, $request->user(), 'can_view_audits', 'id');

        return view('audits.index', [
            'audits' => $activeQuery->paginate(20)->withQueryString(),
            'completedAudits' => $completedQuery->paginate(20, ['*'], 'completed_page')->withQueryString(),
            'status' => $status,
            // Staff can already view finances within each accessible audit.
            'canViewFinances' => true,
            'canCreate' => $canCreate,
            'companies' => $canCreate ? $companies->get() : collect(),
            'auditTypes' => $canCreate ? AuditType::orderBy('name')->get() : collect(),
            'auditUsers' => $canCreate ? User::where('is_active', true)->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['client_admin', 'client_user']))->orderBy('name')->get() : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('auditCreate', [
            'audit_type_id' => ['required', 'exists:audit_types,id'],
            'company_id' => ['required', 'exists:companies,id'], 'number' => ['required', 'string', 'max:80', 'unique:audits,number'],
            'title' => ['required', 'string', 'max:255'], 'manager_id' => ['required', 'exists:users,id'],
            'status' => ['required', 'in:draft,in_progress,done,cancelled'], 'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'], 'contract_value' => ['nullable', 'numeric', 'min:0'],
            'description' => ['nullable', 'string'], 'member_ids' => ['nullable', 'array'], 'member_ids.*' => ['integer', 'exists:users,id'],
        ]);
        abort_unless($this->access->canViewCompany($request->user(), (int) $data['company_id'], 'can_view_audits'), 403);
        $members = $data['member_ids'] ?? [];
        $auditType = AuditType::findOrFail($data['audit_type_id']);
        unset($data['member_ids'], $data['audit_type_id']);
        $audit = DB::transaction(function () use ($data, $members, $auditType, $request) {
            $audit = Audit::create($data + ['created_by' => $request->user()->id]);
            $audit->members()->sync(array_unique([...$members, (int) $audit->manager_id]));
            $audit->surveys()->create([
                'audit_type_id' => $auditType->id, 'audit_type_version_id' => $auditType->currentVersion()?->id,
                'title' => $auditType->name, 'status' => 'draft', 'created_by' => $request->user()->id,
            ]);

            return $audit;
        });

        return redirect()->route('audits.show', $audit)->with('success', 'Audyt został utworzony.');
    }

    public function copy(Request $request, Audit $audit): RedirectResponse
    {
        $this->ensureAccess($request, $audit);
        abort_unless($this->canManage($request), 403);
        $data = $request->validateWithBag('auditCopy', [
            'confirm_copy' => ['required', 'accepted'],
            'number' => ['required', 'string', 'max:80', 'unique:audits,number'],
            'title' => ['required', 'string', 'max:255'],
        ]);
        unset($data['confirm_copy']);
        $copy = DB::transaction(function () use ($request, $audit, $data) {
            $audit->load(['members', 'tasks', 'surveys']);
            $copy = $audit->replicate(['public_gantt_token']);
            $copy->fill($data + ['status' => 'draft', 'created_by' => $request->user()->id]);
            $copy->save();
            $copy->members()->sync($audit->members->modelKeys());
            $taskCopies = [];
            foreach ($audit->tasks as $task) {
                $taskCopy = $task->replicate(['depends_on_task_id', 'deleted_by', 'completion_confirmations', 'board_revision']);
                $taskCopy->fill(['audit_id' => $copy->id, 'status' => 'todo', 'progress' => 0,
                    'created_by' => $request->user()->id]);
                $taskCopy->save();
                $taskCopies[$task->id] = $taskCopy;
            }
            foreach ($audit->tasks as $task) {
                if (isset($taskCopies[$task->depends_on_task_id])) {
                    $taskCopies[$task->id]->update(['depends_on_task_id' => $taskCopies[$task->depends_on_task_id]->id]);
                }
            }
            foreach ($audit->surveys as $survey) {
                $copy->surveys()->create([
                    'audit_type_id' => $survey->audit_type_id, 'audit_type_version_id' => $survey->audit_type_version_id,
                    'title' => $survey->title, 'status' => 'draft', 'created_by' => $request->user()->id,
                ]);
            }

            return $copy;
        });

        return redirect()->route('audits.show', $copy)->with('success', 'Utworzono kopię audytu z pustymi ankietami.');
    }

    public function destroy(Request $request, Audit $audit): RedirectResponse
    {
        abort_unless($request->user()->hasRole('superadmin'), 403);
        $this->ensureAccess($request, $audit);
        $request->validate(['confirm_delete' => ['required', 'accepted']]);
        DB::transaction(function () use ($audit, $request) {
            $audit->tasks()->get()->each(function (Task $task) use ($request) {
                $task->update(['deleted_by' => $request->user()->id]);
                $task->delete();
            });
            $audit->delete();
        });

        return redirect()->route('companies.show', ['company' => $audit->company_id, 'tab' => 'audits'])
            ->with('success', 'Audyt usunięto z aktywnej listy. Dane i pliki zostały zachowane.');
    }

    public function show(Request $request, Audit $audit): View
    {
        $this->ensureAccess($request, $audit);
        app(ProjectScheduleDelayService::class)->syncAudit($audit->id);
        $audit->load(['company', 'manager', 'members', 'tasks.participants', 'tasks.assignedUser', 'financialEntries', 'documents.uploader', 'surveys.auditType', 'energyPassports.template', 'isoSectionDocuments' => fn ($query) => $query->metadata()->with('uploader'), 'isoImplementationResponses']);
        $audit->load(['financeGroups.entries', 'financialEntries.financeGroup', 'financialEntries.supplierCompany', 'documentFolders.documents.uploader', 'documentLinks']);
        $documentSharing = app(WorkspaceDocumentSharing::class);
        $documentNormalAccess = $documentSharing->normalAccess($request->user(), $audit);
        $documentShareCandidates = $documentSharing->hasSharingPermission($request->user()) ? $documentSharing->candidates($audit) : collect();
        $documentSharing->prepare($audit, $request->user());
        $timelineItems = $audit->tasks
            ->map(fn (Task $task) => $this->taskTimelinePayload($audit, $task))->values();

        return view('audits.show', [
            'audit' => $audit,
            'documentNormalAccess' => $documentNormalAccess,
            'documentShareCandidates' => $documentShareCandidates,
            'users' => User::query()->where('is_active', true)->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['client_admin', 'client_user']))->orderBy('name')->get(),
            'passportTemplates' => EnergyPassportTemplate::query()->orderBy('category')->orderBy('name')->get(),
            'auditTypes' => AuditType::query()->orderBy('name')->get(),
            'timelineItems' => $timelineItems,
            'canManage' => $this->canManage($request),
            'canManageSchedule' => $this->canManage($request) || $request->user()->can('audits.schedule.manage'),
            'clientView' => false,
            'canViewFinances' => true,
            'suppliers' => Company::suppliers()->whereNull('archived_at')->orderBy('name')->get(),
            'trainingVideos' => IsoTrainingVideo::query()->latest()->get(),
            'trainingPresentations' => IsoPresentation::query()->latest()->get()->groupBy('section_id'),
            'templateDocuments' => IsoSectionDocument::query()->metadata()->where('scope', 'template')->with('uploader')->get()->groupBy('section_id'),
            'clientDocuments' => $audit->isoSectionDocuments->where('scope', 'client')->groupBy('section_id'),
            'isoImplementationResponses' => $audit->isoImplementationResponses->keyBy(fn ($response) => $response->section_id.'|'.$response->action_key),
        ]);
    }

    public function update(Request $request, Audit $audit): RedirectResponse
    {
        $this->ensureAccess($request, $audit);
        $data = $request->validate([
            'number' => ['required', 'string', 'max:80', 'unique:audits,number,'.$audit->id], 'title' => ['required', 'string', 'max:255'],
            'manager_id' => ['required', 'exists:users,id'], 'status' => ['required', 'in:draft,in_progress,done,cancelled'],
            'start_date' => ['nullable', 'date'], 'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'contract_value' => ['nullable', 'numeric', 'min:0'], 'description' => ['nullable', 'string'],
            'member_ids' => ['nullable', 'array'], 'member_ids.*' => ['integer', 'exists:users,id'],
        ]);
        $members = $data['member_ids'] ?? [];
        unset($data['member_ids']);
        $audit->update($data);
        $audit->members()->sync(array_unique([...$members, (int) $audit->manager_id]));

        return back()->with('success', 'Dane audytu zostały zapisane.');
    }

    public function storeTask(Request $request, Audit $audit): RedirectResponse|JsonResponse
    {
        $this->ensureAccess($request, $audit);
        $request->validate(['google_calendar_sync' => ['sometimes', 'boolean']]);
        $data = $request->validate(['title' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string'], 'assigned_to' => ['nullable', 'exists:users,id'], 'depends_on_task_id' => ['nullable', 'integer', 'exists:tasks,id'], 'start_date' => ['required', 'date'], 'due_date' => ['required', 'date', 'after_or_equal:start_date'], 'status' => ['required', 'in:todo,in_progress,done'], 'priority' => ['required', 'in:low,medium,high'], 'progress' => ['required', 'integer', 'between:0,100'], 'is_milestone' => ['sometimes', 'boolean']]);
        if ($data['is_milestone'] ?? false) {
            $data['due_date'] = $data['start_date'];
        }
        $participants = $this->scheduleExtras($request, $audit, $data);
        $this->validateAuditTaskRelations($audit, $data['assigned_to'] ?? null, $data['depends_on_task_id'] ?? null);
        $task = DB::transaction(function () use ($audit, $data, $request, $participants) {
            $task = $audit->tasks()->create($data + ['company_id' => $audit->company_id, 'created_by' => $request->user()->id, 'project_position' => ((int) $audit->tasks()->max('project_position')) + 1]);
            $task->participants()->sync($participants ?? []);
            app(GoogleCalendarTaskService::class)->assign($task, $request->user(), $request->boolean('google_calendar_sync'));

            return $task;
        });
        if ($request->expectsJson()) {
            return response()->json($this->taskTimelinePayload($audit, $task->load('assignedUser')), 201);
        }

        return back()->with('success', 'Zadanie audytowe zostało dodane.');
    }

    public function destroyTask(Request $request, Audit $audit, Task $task): RedirectResponse|JsonResponse
    {
        $this->ensureAccess($request, $audit);
        abort_unless($task->audit_id === $audit->id, 404);
        app(TaskCompletionService::class)->assertStageContentEditable($task, $request->user());
        $task->delete();

        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', 'Zadanie zostało usunięte.');
    }

    public function updateTask(Request $request, Audit $audit, Task $task): RedirectResponse|JsonResponse
    {
        $this->ensureAccess($request, $audit);
        $request->validate(['google_calendar_sync' => ['sometimes', 'boolean'], 'gantt_undo' => ['sometimes', 'boolean']]);
        abort_unless($task->audit_id === $audit->id, 404);
        app(TaskCompletionService::class)->assertStageContentEditable($task, $request->user());
        $data = $request->validate(['title' => ['sometimes', 'required', 'string', 'max:255'], 'description' => ['sometimes', 'nullable', 'string'], 'assigned_to' => ['sometimes', 'nullable', 'exists:users,id'], 'depends_on_task_id' => ['sometimes', 'nullable', 'integer', 'exists:tasks,id'], 'start_date' => ['sometimes', 'date'], 'due_date' => ['sometimes', 'date', 'after_or_equal:start_date'], 'status' => ['sometimes', 'in:todo,in_progress,done'], 'priority' => ['sometimes', 'in:low,medium,high'], 'progress' => ['required', 'integer', 'between:0,100'], 'is_milestone' => ['sometimes', 'boolean']]);
        $participants = $this->scheduleExtras($request, $audit, $data);
        $this->validateAuditTaskRelations($audit, $data['assigned_to'] ?? $task->assigned_to, $data['depends_on_task_id'] ?? $task->depends_on_task_id, $task);
        $data['status'] ??= $data['progress'] >= 100 ? 'done' : ($data['progress'] > 0 ? 'in_progress' : 'todo');
        if (($data['is_milestone'] ?? $task->is_milestone) && isset($data['start_date'])) {
            $data['due_date'] = $data['start_date'];
        }
        if ($data['status'] === 'done') {
            $data['progress'] = 100;
        }
        $change = function () use ($task, $data, $request, $participants) {
            if ($request->boolean('gantt_undo')) {
                $task->refresh();
            }
            $task->update($data);
            if ($participants !== null) {
                $task->participants()->sync($participants);
            }
            app(GoogleCalendarTaskService::class)->assign($task, $request->user(), $request->boolean('google_calendar_sync'));
        };
        $undoToken = $request->boolean('gantt_undo') ? app(ScheduleUndoService::class)->record($audit, $request->user()->id, $change) : null;
        if (! $request->boolean('gantt_undo')) {
            DB::transaction($change);
        }

        if ($request->expectsJson()) {
            $payload = $this->taskTimelinePayload($audit, $task->load(['assignedUser', 'participants']));
            $payload['project_tasks'] = $audit->tasks()->with(['assignedUser', 'participants'])->get()->map(fn (Task $item) => $this->taskTimelinePayload($audit, $item))->values();

            $payload['gantt_undo_token'] = $undoToken;

            return response()->json($payload);
        }

        return redirect()->route('audits.show', ['audit' => $audit, 'tab' => 'schedule'])->with('success', 'Zadanie zostało zaktualizowane.');
    }

    public function undoGantt(Request $request, Audit $audit, ScheduleUndoService $undo): JsonResponse
    {
        $this->ensureAccess($request, $audit);
        $data = $request->validate(['token' => ['required_without:tokens', 'string', 'max:2000000'], 'tokens' => ['required_without:token', 'array', 'min:1', 'max:1000'], 'tokens.*' => ['required', 'string', 'max:2000000']]);
        $undo->undoGesture($audit, $request->user()->id, $data['tokens'] ?? [$data['token']]);

        return response()->json(['project_tasks' => $audit->tasks()->with(['assignedUser', 'participants'])->get()->map(fn (Task $task) => $this->taskTimelinePayload($audit, $task))->values()]);
    }

    public function reorderTasks(Request $request, Audit $audit): JsonResponse
    {
        $this->ensureAccess($request, $audit);
        $data = $request->validate(['order' => ['required', 'array'], 'order.*' => ['required', 'integer', 'distinct', 'exists:tasks,id']]);
        abort_unless($audit->tasks()->whereIn('id', $data['order'])->count() === count($data['order']) && $audit->tasks()->count() === count($data['order']), 422);
        $change = function () use ($audit, $data) {
            foreach ($data['order'] as $position => $taskId) {
                $audit->tasks()->findOrFail($taskId)->update(['project_position' => $position]);
            }

        };
        $undoToken = app(ScheduleUndoService::class)->record($audit, $request->user()->id, $change);

        return response()->json(['success' => true, 'gantt_undo_token' => $undoToken]);
    }

    public function bulkDestroyTasks(Request $request, Audit $audit): JsonResponse
    {
        $this->ensureAccess($request, $audit);
        $data = $request->validate(['task_ids' => ['required', 'array', 'min:1'], 'task_ids.*' => ['required', 'integer', 'distinct']]);
        $tasks = $audit->tasks()->whereKey($data['task_ids']);
        abort_unless((clone $tasks)->count() === count($data['task_ids']), 422);
        $count = $tasks->count();
        foreach ($tasks->get() as $task) {
            app(TaskCompletionService::class)->assertStageContentEditable($task, $request->user());
        }
        DB::transaction(fn () => $tasks->get()->each->delete());

        return response()->json(['success' => true, 'deleted' => $count]);
    }

    public function exportGantt(Request $request, Audit $audit): BinaryFileResponse
    {
        $this->ensureAccess($request, $audit);

        return Excel::download(new ProjectGanttExport($audit), 'Harmonogram_'.Str::slug($audit->number ?: $audit->title, '_').'.xlsx');
    }

    public function importGantt(Request $request, Audit $audit, ProjectGanttImportService $importer): RedirectResponse
    {
        $this->ensureAccess($request, $audit);
        $data = $request->validateWithBag('ganttImport', ['file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'], 'new_start_date' => ['nullable', 'date']]);
        $report = $importer->import($audit, $data['file'], $data['new_start_date'] ?? null, $request->user());

        return redirect()->route('audits.show', ['audit' => $audit, 'tab' => 'schedule'])->with('success', "Import harmonogramu zakończony: dodano {$report['inserted']} zadań.")->with('gantt_import_report', $report);
    }

    public function storeSurvey(Request $request, Audit $audit): RedirectResponse
    {
        $this->ensureAccess($request, $audit);
        $data = $request->validate(['audit_type_id' => ['required', 'exists:audit_types,id'], 'status' => ['required', 'in:draft,ready,completed'], 'notes' => ['nullable', 'string']]);
        $auditType = AuditType::query()->findOrFail($data['audit_type_id']);
        $currentVersion = $auditType->currentVersion();
        $audit->surveys()->create($data + [
            'title' => $auditType->name,
            'audit_type_version_id' => $currentVersion?->id,
            'created_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Ankieta audytowa została dodana.');
    }

    public function destroySurvey(Request $request, Audit $audit, AuditSurvey $survey): RedirectResponse
    {
        $this->ensureAccess($request, $audit);
        abort_unless($survey->audit_id === $audit->id, 404);
        $survey->delete();

        return back()->with('success', 'Ankieta została usunięta.');
    }

    public function updateSurvey(Request $request, Audit $audit, AuditSurvey $survey): RedirectResponse
    {
        $this->ensureAccess($request, $audit);
        abort_unless($survey->audit_id === $audit->id, 404);
        $survey->update($request->validate([
            'status' => ['required', 'in:draft,ready,completed'], 'notes' => ['nullable', 'string', 'max:10000'],
        ]));

        return redirect()->route('audits.show', ['audit' => $audit, 'tab' => 'surveys'])->with('success', 'Dane audytu zostały zapisane.');
    }

    public function storePassport(Request $request, Audit $audit): RedirectResponse
    {
        $this->ensureAccess($request, $audit);
        $data = $request->validate(['template_id' => ['required', 'exists:energy_passport_templates,id'], 'name' => ['required', 'string', 'max:255'], 'asset_identifier' => ['nullable', 'string', 'max:120'], 'location' => ['nullable', 'string', 'max:255']]);
        $passport = EnergyPassport::create($data + ['audit_id' => $audit->id, 'company_id' => $audit->company_id, 'status' => 'draft', 'created_by' => $request->user()->id]);

        return redirect()->route('energy-passports.edit', $passport)->with('success', 'Paszport został dodany do audytu.');
    }

    public function downloadDocument(Request $request, Audit $audit, Document $document)
    {
        $this->ensureAccess($request, $audit);
        abort_unless($document->audit_id === $audit->id, 404);
        $this->authorize('view', $document);
        abort_unless(Storage::disk('local')->exists($document->stored_path), 404);

        if ($request->query('preview') === 'image') {
            return app(DocumentImagePreview::class)->response($document);
        }

        return Storage::disk('local')->download($document->stored_path, $document->original_filename);
    }

    public function storeIsoDocument(Request $request, Audit $audit): RedirectResponse
    {
        $this->ensureAccess($request, $audit);
        $this->ensureIsoAudit($audit);
        abort_unless($this->canManage($request), 403);
        $data = $request->validate([
            'section_id' => ['required', 'string', 'max:40'], 'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'], 'document_year' => ['nullable', 'integer', 'between:2000,2200'],
            'version_number' => ['required', 'string', 'max:40'], 'files' => ['required', 'array', 'min:1', 'max:20'],
            'files.*' => ['file', 'max:30720', new SafeDocumentUpload],
        ]);
        $this->ensureIsoSection($data['section_id']);
        foreach ($request->file('files') as $file) {
            $safeName = now()->format('YmdHis').'_'.Str::random(12).'_'.preg_replace('/[^A-Za-z0-9._-]/', '_', $file->getClientOriginalName());
            $path = 'iso50001/client/'.$audit->id.'/'.$data['section_id'].'/'.$safeName;
            abort_unless(Storage::disk('local')->put($path, $file->getContent()), 500, 'Nie udało się zapisać dokumentu.');
            IsoSectionDocument::create([
                'audit_id' => $audit->id, 'section_id' => $data['section_id'], 'scope' => 'client',
                'title' => count($request->file('files')) === 1 && filled($data['title'] ?? null) ? $data['title'] : pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
                'description' => $data['description'] ?? null, 'document_year' => $data['document_year'] ?? now()->year,
                'version_number' => $data['version_number'], 'original_filename' => $file->getClientOriginalName(),
                'stored_path' => $path, 'mime_type' => $file->getMimeType() ?? 'application/octet-stream', 'size' => $file->getSize(), 'uploaded_by' => $request->user()->id,
            ]);
        }

        return redirect()->route('audits.show', ['audit' => $audit, 'tab' => 'iso50001', 'section' => $data['section_id']])->with('success', 'Dokumentacja klienta została dodana.');
    }

    public function downloadIsoDocument(Request $request, Audit $audit, IsoSectionDocument $document)
    {
        $this->ensureAccess($request, $audit);
        abort_unless($document->scope === 'client' && $document->audit_id === $audit->id, 404);
        $contents = $document->contents();
        abort_unless($contents !== null, 404);

        return response()->streamDownload(static function () use ($contents): void {
            echo $contents;
        }, $document->original_filename, ['Content-Type' => $document->mime_type ?: 'application/octet-stream']);
    }

    public function destroyIsoDocument(Request $request, Audit $audit, IsoSectionDocument $document): RedirectResponse
    {
        $this->ensureAccess($request, $audit);
        abort_unless($request->user()->hasAnyRole(['admin', 'superadmin']), 403);
        abort_unless($document->scope === 'client' && $document->audit_id === $audit->id, 404);
        Storage::disk('local')->delete($document->stored_path);
        $section = $document->section_id;
        $document->delete();

        return redirect()->route('audits.show', ['audit' => $audit, 'tab' => 'iso50001', 'section' => $section])->with('success', 'Dokument klienta został usunięty.');
    }

    private function ensureIsoSection(string $sectionId): void
    {
        $ids = collect(config('iso50001.chapters', []))->flatMap(fn (array $chapter) => [$chapter['id'], ...collect($chapter['items'] ?? [])->pluck('id')->all()]);
        abort_unless($ids->containsStrict($sectionId), 422);
    }

    private function ensureIsoAudit(Audit $audit): void
    {
        abort_unless($audit->surveys()->whereHas('auditType', fn ($types) => $types->where('slug', 'iso50001'))->exists(), 404);
    }

    private function ensureAccess(Request $request, Audit $audit): void
    {
        abort_unless($this->access->canViewCompany($request->user(), $audit->company_id, 'can_view_audits'), 403);
    }

    private function validateAuditTaskRelations(Audit $audit, ?int $assigneeId, ?int $dependencyId, ?Task $task = null): void
    {
        if ($assigneeId && ! $audit->members()->whereKey($assigneeId)->exists() && (int) $audit->manager_id !== $assigneeId) {
            abort(422, 'Osoba odpowiedzialna musi należeć do zespołu audytu.');
        }
        $visited = $task ? [$task->id] : [];
        $parentId = $dependencyId;
        while ($parentId) {
            abort_if(in_array($parentId, $visited, true), 422, 'Ta zależność tworzy pętlę etapów.');
            $visited[] = $parentId;
            $parentId = $audit->tasks()->find($parentId)?->depends_on_task_id;
        }
        if ($dependencyId && (! $audit->tasks()->whereKey($dependencyId)->exists() || $task?->id === $dependencyId)) {
            abort(422, 'Zależność musi wskazywać inne zadanie tego audytu.');
        }
    }

    private function scheduleExtras(Request $request, Audit $audit, array &$data): ?array
    {
        $extra = $request->validate(['schedule_cost' => ['sometimes', 'nullable', 'numeric', 'decimal:0,2', 'between:0,9999999999.99'], 'participant_ids' => ['sometimes', 'array', 'max:100'], 'participant_ids.*' => ['integer', 'distinct', 'exists:users,id']]);
        $participants = $extra['participant_ids'] ?? null;
        if ($participants !== null) {
            $team = $audit->members()->pluck('users.id')->push($audit->manager_id)->all();
            if (array_diff($participants, $team)) {
                throw ValidationException::withMessages(['participant_ids' => 'Wybierz osoby z zespołu audytu.']);
            }
        }
        unset($extra['participant_ids']);
        $data = array_merge($data, $extra);

        return $participants;
    }

    private function taskTimelinePayload(Audit $audit, Task $task): array
    {
        return [
            'kind' => $task->is_milestone ? 'milestone' : 'task', 'id' => 'task-'.$task->id, 'db_id' => $task->id,
            'name' => $task->title, 'start' => $task->start_date?->format('Y-m-d'), 'end' => $task->due_date?->format('Y-m-d'),
            'progress' => $task->progress, 'status' => $task->status, 'priority' => $task->priority, 'description' => $task->description,
            'assigned_to' => $task->assigned_to, 'assignee' => $task->assignedUser?->name, 'is_milestone' => $task->is_milestone,
            'dependencies' => $task->depends_on_task_id ? 'task-'.$task->depends_on_task_id : '',
            'update_url' => route('audits.tasks.update', [$audit, $task]), 'delete_url' => route('audits.tasks.destroy', [$audit, $task]),
            'position' => $task->project_position,
            ...$task->scheduleDelayPayload(),
            'schedule_cost' => $task->schedule_cost, 'participant_ids' => $task->participants->pluck('id')->all(), 'participant_names' => $task->participants->pluck('name')->all(),
        ];
    }

    private function canManage(Request $request): bool
    {
        return $this->access->hasFullAccess($request->user()) || $request->user()->can('audits.manage');
    }
}
