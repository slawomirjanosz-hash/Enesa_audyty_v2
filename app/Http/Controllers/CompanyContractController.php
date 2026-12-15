<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Document;
use App\Rules\SafeDocumentUpload;
use App\Services\AuditorAccessService;
use App\Services\CompanyConfidentialityAgreement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class CompanyContractController extends Controller
{
    public function store(Request $request, Company $company): RedirectResponse
    {
        $this->ensureManage($request, $company);
        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:20'],
            'files.*' => ['required', 'file', 'max:20480', 'extensions:pdf,doc,docx', 'mimes:pdf,doc,docx', new SafeDocumentUpload],
        ]);
        $paths = [];
        try {
            DB::transaction(function () use ($request, $company, &$paths) {
                foreach ($request->file('files') as $file) {
                    $path = 'documents/'.$company->folderSlug().'/contracts/'.Str::uuid().'.'.$file->getClientOriginalExtension();
                    $paths[] = $path;
                    $this->save($company, $path, $file->getClientOriginalName(), $file->getContent(), $file->getMimeType() ?? 'application/octet-stream', 'signed_upload', $request->user()->id);
                }
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($paths);
            throw $e;
        }

        return $this->back($company, 'Umowa została zapisana w katalogu Umowy.');
    }

    public function generate(Request $request, Company $company, CompanyConfidentialityAgreement $agreement): RedirectResponse
    {
        $this->ensureManage($request, $company);
        $data = $request->validate(['project_name' => ['nullable', 'string', 'max:200']]);
        $pdf = $agreement->pdf($company, trim($data['project_name'] ?? '') ?: null);
        $name = 'Umowa_poufnosci_'.Str::slug(Str::limit($company->name, 70, '')).'_'.now()->format('Y-m-d_His').'.pdf';
        $path = 'documents/'.$company->folderSlug().'/contracts/'.Str::uuid().'.pdf';
        try {
            $this->save($company, $path, $name, $pdf, 'application/pdf', 'nda_draft', $request->user()->id);
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        return $this->back($company, 'Wygenerowano umowę poufności (PDF) i zapisano w katalogu Umowy. Dokument jest gotowy do uzupełnienia reprezentantów i podpisania.');
    }

    private function save(Company $company, string $path, string $name, string $bytes, string $mime, string $kind, int $userId): void
    {
        abort_unless(Storage::disk('local')->put($path, $bytes), 500, 'Nie udało się zapisać umowy.');
        Document::create(['company_id' => $company->id, 'type' => 'upload', 'contract_kind' => $kind,
            'original_filename' => $name, 'stored_path' => $path, 'mime_type' => $mime, 'size' => strlen($bytes), 'uploaded_by' => $userId]);
    }

    private function ensureManage(Request $request, Company $company): void
    {
        $this->authorize('view', $company);
        abort_unless(app(AuditorAccessService::class)->hasFullAccess($request->user()), 403);
    }

    private function back(Company $company, string $message): RedirectResponse
    {
        return redirect(route('companies.show', $company).'#documents')->with('success', $message)->with('open_contracts', true);
    }
}
