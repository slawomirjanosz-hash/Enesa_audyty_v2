<?php

namespace App\Support;

use App\Models\AuditDocumentFolder;
use App\Models\ProjectDocumentFolder;
use App\Services\WorkspaceDocumentSharing;
use Illuminate\Support\Collection;

class DocumentTree
{
    public static function ancestorIds(Collection $folders, int $id): array
    {
        $byId = $folders->keyBy('id');
        $ids = [];
        while ($id && $byId->has($id) && ! in_array($id, $ids, true)) {
            $ids[] = $id;
            $id = (int) $byId->get($id)->parent_id;
        }

        return $ids;
    }

    /** Build presentation groups only from documents already scoped by the controller. */
    public static function groups(Collection $documents): Collection
    {
        return $documents->groupBy(fn ($document) => $document->isCompanyContract() ? 'contracts' : ($document->project_id ? 'project-'.$document->project_id : ($document->audit_id ? 'audit-'.$document->audit_id : ($document->offer_id ? 'offers' : 'files'))))
            ->map(function ($items, $key) {
                $first = $items->first();
                $title = $first->isCompanyContract() ? 'Umowy' : ($first->project_id ? 'Projekt: '.($first->project?->name ?? '#'.$first->project_id)
                    : ($first->audit_id ? 'Audyt: '.($first->audit?->title ?? '#'.$first->audit_id) : ($first->offer_id ? 'Oferty' : 'Pozostałe dokumenty')));
                $folders = self::nestedFolders($items);

                return ['key' => $key, 'title' => $title, 'documents' => $items, 'folders' => $folders];
            });
    }

    /** Resolve only ancestors of visible documents, never unrelated sibling folders. */
    private static function nestedFolders(Collection $items): Collection
    {
        $first = $items->first();
        $project = (bool) $first->project_id;
        $ownerField = $project ? 'project_id' : 'audit_id';
        $ownerId = $first->{$ownerField};
        $folderField = $project ? 'project_document_folder_id' : 'audit_document_folder_id';
        $relation = $project ? 'projectFolder' : 'auditFolder';
        $class = $project ? ProjectDocumentFolder::class : AuditDocumentFolder::class;
        $allowedFolderIds = null;
        $user = auth()->user();
        $owner = $project ? $first->project : $first->audit;
        $sharing = app(WorkspaceDocumentSharing::class);
        if ($user && $owner && ! $user->hasAnyRole(['client_admin', 'client_user']) && ! $sharing->normalAccess($user, $owner)) {
            $allowedFolderIds = $sharing->sharedFolderIds($user, $owner);
        }
        $models = $items->map(fn ($doc) => $doc->{$relation})->filter(fn ($folder) => $folder && $ownerId && $folder->{$ownerField} === $ownerId)->keyBy('id');
        if ($allowedFolderIds !== null) {
            $models = $models->whereIn('id', $allowedFolderIds);
        }
        while ($models->isNotEmpty()) {
            $pending = $models->pluck('parent_id')->filter()->unique()->reject(fn ($id) => $models->has($id));
            if ($pending->isEmpty()) {
                break;
            }
            $parents = $class::query()->where($ownerField, $ownerId)->whereIn('id', $pending)
                ->when($allowedFolderIds !== null, fn ($query) => $query->whereIn('id', $allowedFolderIds))
                ->get(['id', $ownerField, 'name', 'parent_id']);
            if ($parents->isEmpty()) {
                break;
            }
            foreach ($parents as $parent) {
                $models->put($parent->id, $parent);
            }
        }
        $children = $models->groupBy(fn ($folder) => $models->has($folder->parent_id) ? (int) $folder->parent_id : 0);
        $files = $items->groupBy(fn ($doc) => $models->has($doc->{$folderField}) ? (int) $doc->{$folderField} : 0);
        $build = function (int $parentId) use (&$build, $children, $files, $project): Collection {
            return $children->get($parentId, collect())->mapWithKeys(function ($folder) use (&$build, $files, $project) {
                $descendants = $build($folder->id);
                $documents = $files->get($folder->id, collect());
                $key = ($project ? 'project-folder-' : 'audit-folder-').$folder->id;

                return [$key => ['key' => $key, 'title' => $folder->name, 'documents' => $documents, 'children' => $descendants,
                    'fileCount' => $documents->count() + $descendants->sum('fileCount'), 'bytes' => (int) $documents->sum('size') + $descendants->sum('bytes')]];
            });
        };
        $nodes = $build(0);
        if ($files->has(0)) {
            $documents = $files->get(0);
            $nodes->put('root', ['key' => 'root', 'title' => 'Folder główny', 'documents' => $documents, 'children' => collect(), 'fileCount' => $documents->count(), 'bytes' => (int) $documents->sum('size')]);
        }

        return $nodes;
    }
}
