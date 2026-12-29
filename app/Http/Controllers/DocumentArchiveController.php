<?php

namespace App\Http\Controllers;

use App\Models\CompanySettings;
use App\Models\Document;
use App\Services\DocumentArchive;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DocumentArchiveController extends Controller
{
    public function __invoke(Request $request, DocumentArchive $archive): BinaryFileResponse
    {
        $data = $request->validate([
            'document_ids' => ['required', 'array', 'min:1', 'max:'.DocumentArchive::MAX_FILES],
            'document_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);
        $documents = Document::with(['offer', 'project', 'projectFolder.project', 'audit', 'auditFolder'])
            ->whereKey($data['document_ids'])->get()->keyBy('id');
        abort_unless($documents->count() === count($data['document_ids']), 404);
        $modules = CompanySettings::first()?->enabled_modules ?? CompanySettings::defaultModules();

        // Check the entire selection before opening or disclosing any file.
        foreach ($documents as $document) {
            $module = $document->project_id !== null || $document->project_document_folder_id !== null ? 'projects'
                : ($document->audit_id !== null || $document->audit_document_folder_id !== null ? 'audits' : 'documents');
            abort_unless(in_array('documents', $modules, true) || in_array($module, $modules, true), 403);
            $this->authorize('view', $document);
            if ($document->offer_id !== null && $document->offer?->company_id !== null) {
                $this->authorize('viewPrices', $document->offer);
            }
        }

        return $archive->download(collect($data['document_ids'])->map(fn ($id) => $documents->get($id)));
    }
}
