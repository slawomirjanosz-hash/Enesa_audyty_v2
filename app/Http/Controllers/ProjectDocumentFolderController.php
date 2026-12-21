<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectDocumentFolder;
use App\Models\ProjectDocumentShare;
use App\Services\WorkspaceDocumentSharing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProjectDocumentFolderController extends Controller
{
    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('update', $project);
        $folder = DB::transaction(function () use ($request, $project) {
            // Serialize sibling-name validation, including root folders (NULL parent).
            $project->newQuery()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            $request->merge(['name' => trim((string) $request->input('name'))]);
            $parent = $request->validate(['parent_id' => ['nullable', 'integer']])['parent_id'] ?? null;
            if ($parent !== null) {
                $project->documentFolders()->lockForUpdate()->findOrFail($parent);
            }
            $data = $request->validate(['name' => ['required', 'string', 'max:120', Rule::unique('project_document_folders')->where('project_id', $project->id)->where('parent_id', $parent)]]);

            return $project->documentFolders()->create($data + ['parent_id' => $parent, 'created_by' => $request->user()->id]);
        });

        return $this->back($project, 'Katalog dokumentów został utworzony.')->with('document_folder', 'project-folder-'.$folder->id);
    }

    public function destroy(Project $project, ProjectDocumentFolder $folder): RedirectResponse
    {
        $this->authorize('update', $project);
        abort_unless($folder->project_id === $project->id, 404);
        $deleted = DB::transaction(function () use ($folder) {
            $folder->newQuery()->whereKey($folder->id)->lockForUpdate()->firstOrFail();
            if ($folder->documents()->exists() || $folder->children()->exists()) {
                return false;
            }
            $folder->delete();

            return true;
        });
        if (! $deleted) {
            return $this->back($project, 'Najpierw usuń lub przenieś pliki i podkatalogi.', 'error');
        }

        return $this->back($project, 'Pusty katalog i jego linki zostały usunięte.');
    }

    public function share(Request $request, Project $project, ProjectDocumentFolder $folder): RedirectResponse
    {
        $this->authorize('update', $project);
        abort_unless(app(WorkspaceDocumentSharing::class)->hasSharingPermission($request->user()), 403);
        abort_unless($folder->project_id === $project->id, 404);
        $data = $request->validate([
            'access_level' => ['required', Rule::in(array_keys(ProjectDocumentShare::ACCESS_LEVELS))],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);
        $folder->shares()->create($data + ['active' => true, 'created_by' => $request->user()->id]);

        return $this->back($project, 'Link do katalogu został utworzony.');
    }

    public function revoke(Project $project, ProjectDocumentFolder $folder, ProjectDocumentShare $share): RedirectResponse
    {
        $this->authorize('update', $project);
        abort_unless(app(WorkspaceDocumentSharing::class)->hasSharingPermission(auth()->user()), 403);
        abort_unless($folder->project_id === $project->id && $share->project_document_folder_id === $folder->id, 404);
        $share->update(['active' => false]);

        return $this->back($project, 'Link został wyłączony.');
    }

    public function updateAccess(Request $request, Project $project, ProjectDocumentFolder $folder, ProjectDocumentShare $share): RedirectResponse
    {
        $this->authorize('update', $project);
        abort_unless(app(WorkspaceDocumentSharing::class)->hasSharingPermission($request->user()), 403);
        abort_unless($folder->project_id === $project->id && $share->project_document_folder_id === $folder->id, 404);
        $data = $request->validate(['access_level' => ['required', Rule::in(array_keys(ProjectDocumentShare::ACCESS_LEVELS))]]);
        $share->update($data);

        return $this->back($project, 'Uprawnienia linku zostały zapisane. Adres linku pozostaje ten sam.');
    }

    private function back(Project $project, string $message, string $key = 'success'): RedirectResponse
    {
        return redirect()->route('projects.show', ['project' => $project, 'tab' => 'documents'])->with($key, $message);
    }
}
