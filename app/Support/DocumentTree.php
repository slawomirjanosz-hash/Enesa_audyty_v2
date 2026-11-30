<?php

namespace App\Support;

use Illuminate\Support\Collection;

class DocumentTree
{
    /** Build presentation groups only from documents already scoped by the controller. */
    public static function groups(Collection $documents): Collection
    {
        return $documents->groupBy(fn ($document) => $document->project_id ? 'project-'.$document->project_id : ($document->audit_id ? 'audit-'.$document->audit_id : ($document->offer_id ? 'offers' : 'files')))
            ->map(function ($items, $key) {
                $first = $items->first();
                $title = $first->project_id ? 'Projekt: '.($first->project?->name ?? '#'.$first->project_id)
                    : ($first->audit_id ? 'Audyt: '.($first->audit?->title ?? '#'.$first->audit_id) : ($first->offer_id ? 'Oferty' : 'Pozostałe dokumenty'));
                $folders = $items->groupBy(fn ($document) => $document->project_document_folder_id ? 'project-folder-'.$document->project_document_folder_id : ($document->audit_document_folder_id ? 'audit-folder-'.$document->audit_document_folder_id : 'root'))
                    ->map(function ($files, $folderKey) {
                        $first = $files->first();

                        return ['key' => $folderKey, 'title' => $first->projectFolder?->name ?? $first->auditFolder?->name ?? 'Dokumenty bez katalogu', 'documents' => $files];
                    });

                return ['key' => $key, 'title' => $title, 'documents' => $items, 'folders' => $folders];
            });
    }
}
