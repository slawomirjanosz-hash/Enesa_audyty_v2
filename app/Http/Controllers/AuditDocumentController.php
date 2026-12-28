<?php

namespace App\Http\Controllers;

use App\Models\Audit;
use App\Models\AuditDocumentFolder;
use App\Models\Document;
use App\Rules\SafeDocumentUpload;
use App\Services\DocumentFileStore;
use App\Services\DocumentImagePreview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AuditDocumentController extends Controller
{
    public function storeDocument(Request $request, Audit $audit): RedirectResponse
    {
        $this->authorize('update', $audit);
        $data = $request->validate([
            'file' => ['nullable', 'file', 'max:'.config('documents.workspace_upload_max_kb'), new SafeDocumentUpload, 'required_without:files'],
            'files' => ['nullable', 'array', 'min:1', 'max:20', 'required_without:file'],
            'files.*' => ['file', 'max:'.config('documents.workspace_upload_max_kb'), new SafeDocumentUpload],
            'audit_document_folder_id' => ['nullable', 'integer', 'exists:audit_document_folders,id'],
        ]);
        $folder = ! empty($data['audit_document_folder_id'])
            ? AuditDocumentFolder::where('audit_id', $audit->id)->findOrFail($data['audit_document_folder_id'])
            : null;
        $files = $request->hasFile('files') ? $request->file('files') : [$request->file('file')];
        foreach ($files as $file) {
            $originalName = $file->getClientOriginalName();
            $safeName = now()->format('YmdHis').'_'.Str::random(10).'_'.preg_replace('/[^A-Za-z0-9._-]/', '_', $originalName);
            $relativePath = 'audits/'.$audit->id.'/'.$safeName;
            app(DocumentFileStore::class)->create($relativePath, $file->getContent(), [
                'audit_id' => $audit->id,
                'company_id' => $audit->company_id,
                'audit_document_folder_id' => $folder?->id,
                'type' => 'upload',
                'original_filename' => $originalName,
                'stored_path' => $relativePath,
                'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
                'size' => $file->getSize(),
                'uploaded_by' => $request->user()->id,
            ]);
        }

        return redirect()->route('audits.show', ['audit' => $audit, 'tab' => 'documents'])
            ->with('success', count($files) === 1 ? 'Dokument audytu został dodany i zapisany.' : 'Dodano '.count($files).' dokumentów audytu.');
    }

    public function storeFolder(Request $request, Audit $audit): RedirectResponse
    {
        $this->authorize('update', $audit);
        $folder = DB::transaction(function () use ($request, $audit) {
            // Serialize sibling-name validation, including root folders (NULL parent).
            $audit->newQuery()->whereKey($audit->id)->lockForUpdate()->firstOrFail();
            $request->merge(['name' => trim((string) $request->input('name'))]);
            $parent = $request->validate(['parent_id' => ['nullable', 'integer']])['parent_id'] ?? null;
            if ($parent !== null) {
                $audit->documentFolders()->lockForUpdate()->findOrFail($parent);
            }
            $data = $request->validate(['name' => ['required', 'string', 'max:120', Rule::unique('audit_document_folders')->where('audit_id', $audit->id)->where('parent_id', $parent)]]);

            return $audit->documentFolders()->create($data + ['parent_id' => $parent, 'created_by' => $request->user()->id]);
        });

        return redirect()->route('audits.show', ['audit' => $audit, 'tab' => 'documents'])->with('success', 'Folder został utworzony.')->with('document_folder', 'audit-folder-'.$folder->id);
    }

    public function destroyFolder(Audit $audit, AuditDocumentFolder $folder): RedirectResponse
    {
        $this->authorize('update', $audit);
        abort_unless($folder->audit_id === $audit->id, 404);
        DB::transaction(function () use ($folder) {
            $folder->newQuery()->whereKey($folder->id)->lockForUpdate()->firstOrFail();
            abort_if($folder->documents()->exists() || $folder->children()->exists(), 422, 'Najpierw przenieś lub usuń pliki i podkatalogi.');
            $folder->delete();
        });

        return redirect()->route('audits.show', ['audit' => $audit, 'tab' => 'documents']);
    }

    public function move(Request $request, Audit $audit, Document $document): RedirectResponse
    {
        $this->authorize('update', $audit);
        abort_unless($document->audit_id === $audit->id, 404);
        $data = $request->validate(['audit_document_folder_id' => ['nullable', 'integer']]);
        if (! empty($data['audit_document_folder_id'])) {
            $audit->documentFolders()->findOrFail($data['audit_document_folder_id']);
        }
        $document->update(['audit_document_folder_id' => $data['audit_document_folder_id'] ?? null]);

        return redirect()->route('audits.show', ['audit' => $audit, 'tab' => 'documents']);
    }

    public function downloadDocument(Audit $audit, Document $document)
    {
        $this->authorize('view', $audit);
        abort_unless($document->audit_id === $audit->id, 404);
        $this->authorize('view', $document);
        abort_unless(Storage::disk('local')->exists($document->stored_path), 404);

        if (request()->query('preview') === 'image') {
            return app(DocumentImagePreview::class)->response($document);
        }

        return Storage::disk('local')->download($document->stored_path, $document->original_filename);
    }

    public function destroyDocument(Audit $audit, Document $document): RedirectResponse
    {
        $this->authorize('update', $audit);
        abort_unless($document->audit_id === $audit->id, 404);
        Storage::disk('local')->delete($document->stored_path);
        $document->delete();

        return redirect()->back()->with('success', 'Dokument audytu został usunięty.');
    }
}
