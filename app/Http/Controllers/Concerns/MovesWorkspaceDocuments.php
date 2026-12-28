<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Audit;
use App\Models\Document;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

trait MovesWorkspaceDocuments
{
    protected function moveWorkspaceDocument(Request $request, Project|Audit $workspace, Document $document): JsonResponse|RedirectResponse
    {
        $this->authorize('update', $workspace);
        abort_if($request->user()->hasFullReadOnlyAccess(), 403);
        $module = $workspace instanceof Project ? 'projects' : 'audits';
        $ownerField = $workspace instanceof Project ? 'project_id' : 'audit_id';
        $folderField = $workspace instanceof Project ? 'project_document_folder_id' : 'audit_document_folder_id';
        abort_unless($workspace->id === $document->$ownerField, 404);
        $this->authorize('view', $document);
        $data = $request->validate([$folderField => ['present', 'nullable', 'integer']]);
        $folderId = $data[$folderField] ? (int) $data[$folderField] : null;
        if ($folderId !== null) {
            $workspace->documentFolders()->findOrFail($folderId);
        }
        $document->update([$folderField => $folderId]);
        $request->session()->flash('document_folder', $folderId);
        $request->session()->flash('success', 'Dokument został przeniesiony.');
        $redirect = route($module.'.show', [$workspace, 'tab' => 'documents']);

        return $request->expectsJson()
            ? response()->json(['id' => $document->id, 'folder_id' => $folderId, 'redirect' => $redirect])
            : redirect($redirect);
    }
}
