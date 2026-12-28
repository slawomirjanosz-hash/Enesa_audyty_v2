<?php

namespace App\Services;

use App\Models\Audit;
use App\Models\AuditDocumentFolder;
use App\Models\CompanySettings;
use App\Models\Document;
use App\Models\DocumentUserGrant;
use App\Models\Project;
use App\Models\ProjectDocumentFolder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class WorkspaceDocumentSharing
{
    public function owner(Document|ProjectDocumentFolder|AuditDocumentFolder $resource): Project|Audit|null
    {
        if ($resource instanceof Document && ($resource->offer_id || $resource->legal_order_id || (bool) $resource->project_id === (bool) $resource->audit_id)) {
            return null;
        }

        return $resource instanceof ProjectDocumentFolder || ($resource instanceof Document && $resource->project_id)
            ? $resource->project : $resource->audit;
    }

    public function ownerVisible(User $user, Project|Audit $owner): bool
    {
        return $user->is_active && ! $user->hasAnyRole(['client_admin', 'client_user'])
            && CompanySettings::moduleIsEnabled($owner instanceof Project ? 'projects' : 'audits')
            && $user->can('view', $owner);
    }

    public function normalAccess(User $user, Project|Audit $owner): bool
    {
        $access = app(AuditorAccessService::class);

        return $access->hasFullViewAccess($user) || ($owner instanceof Project
            ? $user->canAny(['projects.documents.view', 'projects.documents.manage'])
            : ($user->can('audits.manage') || $access->canViewCompany($user, $owner->company_id, 'can_view_documents')));
    }

    public function folderField(Project|Audit $owner): string
    {
        return $owner instanceof Project ? 'project_document_folder_id' : 'audit_document_folder_id';
    }

    /** Inheritance follows the current tree, and never crosses workspace boundaries. */
    public function sharedFolderIds(User $user, Project|Audit $owner): array
    {
        $folders = $owner->documentFolders()->get(['id', 'parent_id']);
        $ids = DocumentUserGrant::where('user_id', $user->id)->whereIn($this->folderField($owner), $folders->pluck('id'))->pluck($this->folderField($owner))->map(fn ($id) => (int) $id)->all();
        do {
            $before = count($ids);
            $ids = array_values(array_unique(array_merge($ids, $folders->whereIn('parent_id', $ids)->pluck('id')->all())));
        } while (count($ids) > $before);

        return $ids;
    }

    public function sharedDocument(User $user, Document $document): bool
    {
        $owner = $this->owner($document);
        if (! $owner || ! $this->ownerVisible($user, $owner)) {
            return false;
        }
        $folderId = $document->{$this->folderField($owner)};
        if ($folderId && ! $owner->documentFolders()->whereKey($folderId)->exists()) {
            return false;
        }

        return $document->userGrants()->where('user_id', $user->id)->exists()
            || ($folderId && in_array((int) $folderId, $this->sharedFolderIds($user, $owner), true));
    }

    public function hasSharingPermission(User $user): bool
    {
        return ! $user->hasFullReadOnlyAccess() && ! $user->hasAnyRole(['client_admin', 'client_user'])
            && ($user->hasRole('superadmin') || $user->can('documents.share'));
    }

    public function canShare(User $user, Document|ProjectDocumentFolder|AuditDocumentFolder $resource): bool
    {
        $owner = $this->owner($resource);
        if (! $owner || ! $this->ownerVisible($user, $owner) || ! $this->hasSharingPermission($user)) {
            return false;
        }

        return $resource instanceof Document ? $user->can('view', $resource)
            : ($this->normalAccess($user, $owner) || in_array($resource->id, $this->sharedFolderIds($user, $owner), true));
    }

    public function resourceField(Model $resource): string
    {
        return $resource instanceof Document ? 'document_id' : ($resource instanceof ProjectDocumentFolder ? 'project_document_folder_id' : 'audit_document_folder_id');
    }

    public function version(Model $resource): string
    {
        return hash('sha256', $resource->userGrants()->orderBy('id')->pluck('id')->implode(','));
    }

    public function candidates(Project|Audit $owner): Collection
    {
        return User::with(['roles', 'permissions'])->where('is_active', true)->whereHas('roles')
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['client_admin', 'client_user']))
            ->orderBy('name')->get()->filter(fn ($user) => $this->ownerVisible($user, $owner))->values();
    }

    /** Filter before rendering names, counts, links, sizes or folder paths. */
    public function prepare(Project|Audit $owner, User $user): void
    {
        $field = $this->folderField($owner);
        $full = $this->normalAccess($user, $owner);
        $folderIds = $full ? $owner->documentFolders->pluck('id')->all() : $this->sharedFolderIds($user, $owner);
        // The owner and folder tree are already scoped and loaded. Reuse those
        // exact models instead of fetching the same workspace for every file.
        $relation = $owner instanceof Project ? 'project' : 'audit';
        $foldersById = $owner->documentFolders->keyBy('id');
        foreach ($owner->documents as $document) {
            $document->setRelation($relation, $owner);
            $folder = $foldersById->get($document->$field);
            if ($folder) {
                $folder->setRelation($relation, $owner);
            }
            $document->setRelation($relation.'Folder', $folder);
        }
        $documents = $owner->documents->filter(fn ($doc) => $user->can('view', $doc))->values();
        $documents = $documents->map(function ($doc) use ($folderIds, $field) {
            $copy = clone $doc;
            if (! in_array($copy->$field, $folderIds, true)) {
                $copy->$field = null;
            }

            return $copy;
        });
        $folders = $owner->documentFolders->whereIn('id', $folderIds)->map(function ($folder) use ($documents, $field, $folderIds) {
            $copy = clone $folder;
            if (! in_array($copy->parent_id, $folderIds, true)) {
                $copy->parent_id = null;
            }
            $copy->setRelation('documents', $documents->where($field, $folder->id)->values());

            return $copy;
        })->values();
        $owner->setRelation('documents', $documents);
        $owner->setRelation('documentFolders', $folders);
        if (! $full) {
            $owner->setRelation('documentLinks', collect());
        }
    }

    /** Shared entries still require live access to their project/audit in the global document index. */
    public function scopeSharedDocuments(Builder $query, User $user): Builder
    {
        if (! $user->is_active || $user->hasAnyRole(['client_admin', 'client_user'])) {
            return $query->whereRaw('1=0');
        }
        $query->whereNull('offer_id')->whereNull('legal_order_id');

        return $query->where(function ($documents) use ($user) {
            $documents->whereRaw('1=0');
            foreach ([Project::class, Audit::class] as $class) {
                $project = $class === Project::class;
                if (! CompanySettings::moduleIsEnabled($project ? 'projects' : 'audits')) {
                    continue;
                }
                $owners = $class::query()->where(fn ($owners) => $owners
                    ->whereHas('documents.userGrants', fn ($grants) => $grants->where('user_id', $user->id))
                    ->orWhereHas('documentFolders.userGrants', fn ($grants) => $grants->where('user_id', $user->id)))
                    ->get()->filter(fn ($owner) => $this->ownerVisible($user, $owner));
                foreach ($owners as $owner) {
                    $folders = $this->sharedFolderIds($user, $owner);
                    $validFolders = $owner->documentFolders()->pluck('id');
                    $documents->orWhere(fn ($entries) => $entries->where($project ? 'project_id' : 'audit_id', $owner->id)
                        ->whereNull($project ? 'audit_id' : 'project_id')
                        ->where(fn ($valid) => $valid->whereNull($this->folderField($owner))->orWhereIn($this->folderField($owner), $validFolders))
                        ->where(fn ($shared) => $shared->whereHas('userGrants', fn ($grants) => $grants->where('user_id', $user->id))
                            ->orWhereIn($this->folderField($owner), $folders)));
                }
            }
        });
    }
}
