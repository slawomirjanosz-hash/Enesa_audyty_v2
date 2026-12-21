<?php

namespace App\Http\Controllers\Client;

use App\Exports\ProjectGanttExport;
use App\Http\Controllers\Controller;
use App\Models\Audit;
use App\Models\Document;
use App\Models\IsoPresentation;
use App\Models\IsoSectionDocument;
use App\Models\IsoTrainingVideo;
use App\Services\DocumentImagePreview;
use App\Services\ProjectScheduleDelayService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AuditController extends Controller
{
    public function index(): View|RedirectResponse
    {
        $company = request()->user()->companies()->first();
        if (! $company) {
            return redirect()->route('client.dashboard')->with('error', 'Brak przypisanej firmy.');
        }
        $audits = $company->audits()->with('manager')
            ->withCount(['tasks', 'documents', 'surveys', 'energyPassports'])
            ->orderByDesc('created_at')->get();

        return view('client.audits', compact('company', 'audits'));
    }

    public function show(Request $request, Audit $audit): View
    {
        $company = $request->user()->companies()->whereKey($audit->company_id)->firstOrFail();
        $audit->load(['company', 'manager', 'members', 'tasks.assignedUser', 'documents.uploader', 'surveys.auditType', 'energyPassports.template', 'isoSectionDocuments' => fn ($query) => $query->metadata()->with('uploader'), 'isoImplementationResponses']);
        $audit->load(['documentFolders.documents.uploader', 'documentLinks']);
        $isIso50001 = $audit->surveys->contains(fn ($survey) => $survey->auditType?->slug === 'iso50001');
        app(ProjectScheduleDelayService::class)->syncAudit($audit->id);
        $audit->load(['tasks.assignedUser', 'tasks.participants']);
        $timelineItems = $audit->tasks->map(fn ($task) => [
            'kind' => $task->is_milestone ? 'milestone' : 'task', 'id' => 'task-'.$task->id, 'db_id' => $task->id,
            'name' => $task->title, 'start' => $task->start_date?->format('Y-m-d'), 'end' => $task->due_date?->format('Y-m-d'),
            ...$task->scheduleDelayPayload(), 'participant_names' => $task->participants->pluck('name')->all(), 'progress' => $task->progress, 'status' => $task->status, 'priority' => $task->priority, 'description' => $task->description,
            'assigned_to' => $task->assigned_to, 'assignee' => $task->assignedUser?->name, 'is_milestone' => $task->is_milestone,
            'dependencies' => $task->depends_on_task_id ? 'task-'.$task->depends_on_task_id : '', 'position' => $task->project_position,
        ])->values();

        return view('audits.show', [
            'audit' => $audit, 'timelineItems' => $timelineItems, 'canManage' => false,
            'clientView' => true, 'canViewFinances' => false, 'users' => collect(),
            'auditTypes' => collect(), 'passportTemplates' => collect(), 'company' => $company,
            'clientAuditMode' => $isIso50001, 'clientAudit' => $audit,
            'isoChapters' => config('iso50001.chapters', []),
            'trainingVideos' => IsoTrainingVideo::query()->latest()->get(),
            'trainingPresentations' => IsoPresentation::query()->latest()->get()->groupBy('section_id'),
            'templateDocuments' => IsoSectionDocument::query()->metadata()->where('scope', 'template')->with('uploader')->get()->groupBy('section_id'),
            'clientDocuments' => $audit->isoSectionDocuments->where('scope', 'client')->groupBy('section_id'),
            'isoImplementationResponses' => $audit->isoImplementationResponses->keyBy(fn ($response) => $response->section_id.'|'.$response->action_key),
        ]);
    }

    public function downloadDocument(Request $request, Audit $audit, Document $document)
    {
        $request->user()->companies()->whereKey($audit->company_id)->firstOrFail();
        abort_unless($document->audit_id === $audit->id, 404);
        abort_unless(Storage::disk('local')->exists($document->stored_path), 404);

        if (request()->query('preview') === 'image') {
            return app(DocumentImagePreview::class)->response($document);
        }

        return Storage::disk('local')->download($document->stored_path, $document->original_filename);
    }

    public function downloadIsoTemplateDocument(Request $request, Audit $audit, IsoSectionDocument $document)
    {
        $request->user()->companies()->whereKey($audit->company_id)->firstOrFail();
        $this->ensureIsoAudit($audit);
        abort_unless($document->scope === 'template' && $document->audit_id === null, 404);
        abort_unless(Storage::disk('local')->exists($document->stored_path), 404);

        return Storage::disk('local')->download($document->stored_path, $document->original_filename);
    }

    public function downloadIsoDocument(Request $request, Audit $audit, IsoSectionDocument $document)
    {
        $request->user()->companies()->whereKey($audit->company_id)->firstOrFail();
        $this->ensureIsoAudit($audit);
        abort_unless($document->scope === 'client' && $document->audit_id === $audit->id, 404);
        $contents = $document->contents();
        abort_unless($contents !== null, 404);

        return response()->streamDownload(static function () use ($contents): void {
            echo $contents;
        }, $document->original_filename, ['Content-Type' => $document->mime_type ?: 'application/octet-stream']);
    }

    public function destroyIsoDocument(Request $request, Audit $audit, IsoSectionDocument $document): RedirectResponse
    {
        abort_unless($request->user()->hasRole('client_admin'), 403);
        $request->user()->companies()->whereKey($audit->company_id)->firstOrFail();
        $this->ensureIsoAudit($audit);
        abort_unless($document->scope === 'client' && $document->audit_id === $audit->id, 404);
        $section = $document->section_id;
        Storage::disk('local')->delete($document->stored_path);
        $document->delete();

        return redirect()->route('client.audits.show', ['audit' => $audit, 'tab' => 'iso50001', 'section' => $section])
            ->with('success', 'Dokument klienta został usunięty.');
    }

    private function ensureIsoAudit(Audit $audit): void
    {
        abort_unless($audit->surveys()->whereHas('auditType', fn ($types) => $types->where('slug', 'iso50001'))->exists(), 404);
    }

    public function exportGantt(Request $request, Audit $audit): BinaryFileResponse
    {
        $request->user()->companies()->whereKey($audit->company_id)->firstOrFail();

        return Excel::download(new ProjectGanttExport($audit), 'Harmonogram_audytu_'.$audit->id.'.xlsx');
    }
}
