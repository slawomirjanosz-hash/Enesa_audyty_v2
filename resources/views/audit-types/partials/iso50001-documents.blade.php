@if(!isset($audit) && ($auditType->slug ?? '') === 'iso50001' && (in_array($sectionId,['intro','4-1','4-2']) || isset(\App\Models\IsoSystemReview::TITLES[$sectionId])))
<div style="margin:20px 0;padding:18px;border:1px solid #dce5df;border-radius:10px;background:#f5f9f6"><a class="btn" style="display:inline-flex;background:var(--green);color:white;padding:10px 16px;border-radius:8px;text-decoration:none" href="{{route('audit-types.questionnaire-preview',[$auditType,$sectionId])}}">Podgląd ankiety — widok klienta</a><p style="margin:8px 0 0;font-size:13px">Sprawdź pytania i pola bez tworzenia klienta ani audytu.</p></div>
@endif
@if(isset($audit) && $sectionId==='context')
@include('audits.factors.launch')
@endif
@php
    $guidance = config('iso50001-guidance.'.$sectionId, []);
    $suggestedDocuments = $guidance['evidence'] ?? [];
    $documentSectionNumber = collect(config('iso50001.chapters'))->flatMap(fn($chapter) => [$chapter, ...($chapter['items'] ?? [])])->firstWhere('id', $sectionId)['number'] ?? str_replace('-', '.', $sectionId);
    $sectionTemplates = collect($templateDocuments->get($sectionId, []));
    $sectionClientDocuments = isset($clientDocuments) ? collect($clientDocuments->get($sectionId, [])) : collect();
    $isAuditContext = isset($audit);
    $plantEntries = $isAuditContext && $sectionId === 'intro' ? app(\App\Services\QuestionnaireCompletion::class)->audit($audit)['plants'] : collect();
    $canUpload = $isAuditContext ? ($canManage ?? false) : ($canManageTraining ?? false);
    $canDeleteClientDocument = $isAuditContext && (($clientView ?? false)
        ? auth()->user()->hasRole('client_admin')
        : ($canUpload && auth()->user()->hasAnyRole(['admin', 'superadmin'])));
@endphp
@once
<style>
.iso-docs{margin-top:22px;border-top:1px solid #e7e5de;padding-top:18px}.iso-docs-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start}.iso-docs-head h3{margin:0;font-size:15px;color:#263b31}.iso-docs-head p{margin:4px 0 0;font-size:11px;color:#738078}.iso-doc-suggestions{margin:13px 0;padding:12px 14px;border-radius:9px;background:#f7f8f5;border:1px solid #e3e7e2}.iso-doc-suggestions strong{font-size:11px;color:#415148}.iso-doc-suggestions ul{margin:7px 0 0;padding-left:18px;columns:1}.iso-doc-suggestions li{font-size:10.5px;color:#657269;margin-bottom:5px}.iso-doc-columns{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin-top:13px}.iso-doc-box{border:1px solid #e1e5e1;border-radius:10px;background:#fff;overflow:hidden}.iso-doc-box>summary{list-style:none;padding:12px 14px;background:#fafbf9;cursor:pointer;display:flex;align-items:center;justify-content:space-between;gap:8px;font-size:12px;font-weight:800;color:#34483d}.iso-doc-box>summary::-webkit-details-marker{display:none}.iso-doc-count{padding:2px 7px;border-radius:12px;background:#e9f2ed;color:var(--green);font-size:10px}.iso-doc-body{padding:12px}.iso-doc-row{padding:10px 0;border-bottom:1px solid #eee}.iso-doc-row:last-child{border-bottom:0}.iso-doc-title{font-size:11.5px;font-weight:800;color:#26372e;overflow-wrap:anywhere}.iso-doc-meta{font-size:9.5px;color:#7a857e;margin-top:3px}.iso-doc-description{font-size:10px;color:#647169;margin-top:5px}.iso-doc-actions{display:flex;gap:6px;margin-top:7px}.iso-doc-btn{display:inline-flex;align-items:center;gap:4px;padding:5px 8px;border:1px solid #cfd8d2;border-radius:6px;background:#fff;color:var(--green);font:800 9.5px Manrope;text-decoration:none;cursor:pointer}.iso-doc-btn.danger{color:#b91c1c;border-color:#fecaca}.iso-doc-empty{padding:12px;text-align:center;color:#89938d;font-size:10.5px}.iso-doc-form{margin-top:11px;padding-top:11px;border-top:1px dashed #d7ddd8}.iso-doc-grid{display:grid;grid-template-columns:2fr 90px 90px;gap:7px}.iso-doc-form input,.iso-doc-form textarea{width:100%;padding:7px 8px;border:1px solid #d2d7d2;border-radius:6px;font:11px Lato;background:#fff}.iso-doc-form textarea{margin-top:7px;resize:vertical}.iso-doc-file{margin-top:7px}.iso-doc-submit{margin-top:7px;background:var(--green);color:#fff;border:0;border-radius:6px;padding:7px 10px;font:800 10px Manrope;cursor:pointer}@media(max-width:800px){.iso-doc-columns{grid-template-columns:1fr}.iso-doc-suggestions ul{columns:1}.iso-doc-grid{grid-template-columns:1fr 1fr}.iso-doc-grid input:first-child{grid-column:1/-1}}
</style>
<style>.iso-docs-head p,.iso-doc-suggestions strong,.iso-doc-suggestions li,.iso-doc-title,.iso-doc-description,.iso-doc-empty{font-size:13px}.iso-doc-meta,.iso-doc-btn,.iso-doc-submit{font-size:12px}.iso-doc-box>summary{font-size:14px}.iso-doc-form input,.iso-doc-form textarea{font-size:13px}.iso-doc-columns{grid-template-columns:minmax(0,1fr)}.iso-doc-box-client{order:1}.iso-doc-box-template{order:2}.iso-client-doc-table-wrap{overflow-x:auto}.iso-client-doc-table{width:100%;min-width:900px;border-collapse:collapse}.iso-client-doc-table th,.iso-client-doc-table td{padding:11px 10px;border-bottom:1px solid #eceeea;text-align:left;vertical-align:middle}.iso-client-doc-table th{background:#f7f9f7;color:#647169;font:800 11px Manrope;text-transform:uppercase;white-space:nowrap}.iso-client-doc-table td{font-size:13px;color:#536158}.iso-client-doc-table tbody tr:last-child td{border-bottom:0}.iso-client-doc-table .doc-name{min-width:210px;color:#26372e;font-weight:800}.iso-client-doc-table .doc-description{min-width:220px;max-width:360px}.iso-client-doc-table .doc-compact{white-space:nowrap}.iso-client-doc-table .iso-doc-actions{margin-top:0;white-space:nowrap}.iso-client-doc-table .iso-doc-actions form{display:inline-flex}.iso-doc-unavailable{display:inline-flex;align-items:center;gap:4px;padding:5px 8px;border-radius:6px;background:#fff7e6;color:#8a5a00;font:800 11px Manrope}</style>
<style>
.iso-docs .iso-doc-actions{flex-wrap:nowrap;align-items:center;gap:6px}
.iso-docs .iso-doc-actions form{display:inline-flex;margin:0;flex:0 0 auto}
.iso-docs .iso-doc-icon{box-sizing:border-box;width:32px;min-width:32px;max-width:32px;height:32px;padding:0;justify-content:center;flex:0 0 32px;font-size:16px;line-height:1}
.iso-docs .iso-doc-icon:hover{background:#edf3ef}
.iso-docs .iso-doc-icon.danger:hover{background:#fff0ee}
.iso-docs .iso-doc-icon:focus-visible{outline:2px solid var(--green,#1a4d3a);outline-offset:2px}
</style>
@endonce

<div class="iso-docs" id="iso-documents-{{ $sectionId }}">
    @if($sectionId === 'intro' && $isAuditContext)
        <div id="plant-profiles" style="padding:20px;border:1px solid #dce5df;border-radius:12px;background:#f5f9f6;margin-bottom:20px;display:flex;gap:16px;align-items:center;justify-content:space-between;flex-wrap:wrap">
            @include('audits.partials.questionnaire-point-heading',['pointTitle'=>'Profil zakładu','pointHelp'=>'Dane zakładu, energia, instalacje i organizacja pracy. Wypełnij profil i przekaż go do zatwierdzenia.'])
            @php
                $profilePrefix=($clientView??false)?'client.audits.plant-profile.':'audits.plant-profile.';
                $profilesCanWrite=!($clientView??false)&&auth()->user()->can('audits.manage');
                $profileUsers=$profilesCanWrite ? $audit->company->users()->orderBy('name')->get() : collect();
            @endphp
            @if($profilesCanWrite)@include('audits.plant-profile.create-modal')@endif
            <div style="width:100%">
                @include('audits.plant-profile.list',['profileList'=>$plantEntries->pluck('profile'),'profileUsers'=>$profileUsers,'profilesCanWrite'=>$profilesCanWrite,'profilePrefix'=>$profilePrefix])
            </div>
        </div>
    @endif
    <div class="iso-docs-head"><div class="iso-point-title"><h3><i class="ti ti-folders" aria-hidden="true"></i> Dokumentacja punktu {{ $documentSectionNumber }}</h3><x-iso-help :label="'Informacje o dokumentacji punktu '.$documentSectionNumber">
        <p>Dokumenty pozostają przypisane do tego punktu, roku i wersji.</p>
        @if($suggestedDocuments)<strong>Przewidywane dokumenty i dowody:</strong><ul>@foreach($suggestedDocuments as $suggestion)<li>{{ $suggestion }}</li>@endforeach</ul>@endif
    </x-iso-help></div></div>
    <div class="iso-doc-columns">
        <section class="iso-doc-box iso-doc-box-template" aria-label="Dokumenty wzorcowe"><div class="iso-doc-body">
            @forelse($sectionTemplates as $document)
                <div class="iso-doc-row"><div class="iso-doc-title">{{ $document->title }}</div><div class="iso-doc-meta">Rok {{ $document->document_year ?? '—' }} · wersja {{ $document->version_number }} · {{ $document->formattedSize() }} · {{ $document->uploader?->name ?? 'System' }}</div>@if($document->description)<div class="iso-doc-description">{{ $document->description }}</div>@endif
                    <div class="iso-doc-actions">
                        @if($document->isPdf())<a class="iso-doc-btn iso-doc-icon" data-pdf-preview data-pdf-title="{{ $document->title }}" title="Podgląd PDF" aria-label="Podgląd PDF" href="{{ ($clientView ?? false) ? route('client.audits.iso-documents.templates.download', [$audit, $document]) : route('audit-types.iso-documents.download', [$auditType ?? $auditTypes->firstWhere('slug', 'iso50001'), $document]) }}"><i class="ti ti-eye" aria-hidden="true"></i></a>@endif
                        <a class="iso-doc-btn iso-doc-icon" title="Pobierz dokument" aria-label="Pobierz dokument" href="{{ ($clientView ?? false) ? route('client.audits.iso-documents.templates.download', [$audit, $document]) : route('audit-types.iso-documents.download', [$auditType ?? $auditTypes->firstWhere('slug', 'iso50001'), $document]) }}"><i class="ti ti-download" aria-hidden="true"></i></a>
                        @if(!$isAuditContext && $canUpload)<form method="POST" action="{{ route('audit-types.iso-documents.destroy', [$auditType, $document]) }}">@csrf @method('DELETE')<button class="iso-doc-btn iso-doc-icon danger" type="submit" title="Usuń dokument" aria-label="Usuń dokument" onclick="return confirm('Usunąć dokument wzorcowy?')"><i class="ti ti-trash" aria-hidden="true"></i></button></form>@endif
                    </div>
                </div>
            @empty<div class="iso-doc-empty">Nie dodano jeszcze dokumentów wzorcowych.</div>@endforelse
            @if(!$isAuditContext && $canUpload)
                <form class="iso-doc-form" method="POST" enctype="multipart/form-data" action="{{ route('audit-types.iso-documents.store', $auditType) }}">@csrf<input type="hidden" name="section_id" value="{{ $sectionId }}">@include('audit-types.partials.iso50001-document-form-fields')<x-iso-help label="Dodaj dokumenty wzorcowe" :submit="true">Do 20 plików jednocześnie, maksymalnie 30 MB każdy. Dodanie kolejnej wersji nie usuwa poprzedniej.</x-iso-help></form>
            @endif
        </div></section>
        @if($isAuditContext)
        <section class="iso-doc-box iso-doc-box-client" aria-label="Dokumenty klienta"><div class="iso-doc-body">
            @if($sectionClientDocuments->isNotEmpty())
            <div class="iso-client-doc-table-wrap"><table class="iso-client-doc-table"><thead><tr><th>Nazwa dokumentu</th><th>Opis</th><th>Rok</th><th>Wersja</th><th>Rozmiar</th><th>Osoba</th><th>Data utworzenia</th><th data-sortable="false">Akcje</th></tr></thead><tbody>
                @foreach($sectionClientDocuments as $document)@include('audit-types.partials.iso-client-document-row')@endforeach
            </tbody></table></div>
            @else<div class="iso-doc-empty">Nie dodano jeszcze dokumentacji klienta.</div>@endif
            @if($canUpload)
                <form class="iso-doc-form" method="POST" enctype="multipart/form-data" action="{{ route('audits.iso-documents.store', $audit) }}">@csrf<input type="hidden" name="section_id" value="{{ $sectionId }}">@include('audit-types.partials.iso50001-document-form-fields')<x-iso-help label="Dodaj dokumentację klienta" :submit="true">Do 20 plików jednocześnie, maksymalnie 30 MB każdy. Dodanie kolejnej wersji nie usuwa poprzedniej.</x-iso-help></form>
            @endif
        </div></section>
        @endif
    </div>
</div>
