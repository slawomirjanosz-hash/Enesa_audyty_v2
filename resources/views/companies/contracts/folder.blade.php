@php($contracts = $documents->filter(fn($document) => $document->isCompanyContract()))
<x-document-folder title="Umowy" :count="$contracts->count()" :size="\App\Models\Document::formatBytes((int)$contracts->sum('size'))" :folder-key="'company-'.$company->id.'-contracts'" :open="(bool)session('open_contracts')">
    @if(app(\App\Services\AuditorAccessService::class)->hasFullAccess(auth()->user()))
    <div class="document-folder-tools" style="flex-wrap:wrap;align-items:flex-end">
        <x-document-upload :action="route('companies.contracts.store', $company)" folder-field="company_id" :folder-id="$company->id" folder-name="Umowy" accept=".pdf,.doc,.docx" upload-title="Wgraj podpisaną umowę (PDF lub Word, do 20 MB)" :max-file-mb="20" />
        <form method="POST" action="{{ route('companies.contracts.generate', $company) }}" style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;justify-content:flex-end;flex:1 1 420px;min-width:0;max-width:100%" data-nda-generate>
            @csrf
            <label style="display:flex;flex-direction:column;gap:4px;font-size:12px;min-width:0;max-width:100%">Projekt / zakres (opcjonalnie)
                <input type="text" name="project_name" maxlength="200" value="{{ old('project_name') }}" placeholder="Nazwa projektu" style="max-width:100%;width:240px;padding:8px;border:1px solid #d8d3c8;border-radius:7px">
            </label>
            <button type="submit" class="document-tree-button"><i class="ti ti-file-plus" aria-hidden="true"></i> Wygeneruj umowę poufności</button>
        </form>
    </div>
    <p class="document-folder-empty" style="padding:8px 0">Wgraj podpisaną umowę PDF lub Word albo wygeneruj PDF z danymi obu firm, gotowy do podpisania.</p>
    @endif
    @if($contracts->isEmpty())<div class="document-folder-empty">Brak umów.</div>@else
        @include('documents.file-table', ['documents' => $contracts])
    @endif
</x-document-folder>
