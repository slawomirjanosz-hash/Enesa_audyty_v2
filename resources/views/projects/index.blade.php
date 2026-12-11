@extends('layouts.app')

@section('page-title', 'Projekty')

@section('content')
<style>
    .project-card-content{display:block;color:inherit;text-decoration:none}.project-card-actions{margin-top:16px;padding-top:12px;border-top:1px solid #eee;display:flex;justify-content:flex-end}.project-row-actions{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
    .project-overdue-alert{display:inline-flex;align-items:center;justify-content:center;width:24px;height:24px;border-radius:50%;background:#FEE2E2;color:#B91C1C;font-size:16px;font-weight:900;margin-left:7px;vertical-align:middle}
    .project-head{display:flex;justify-content:space-between;gap:20px;align-items:center;margin-bottom:24px}.btn{border:0;border-radius:8px;padding:10px 16px;background:var(--green);color:#fff;font-weight:700;cursor:pointer;text-decoration:none}.filters{display:flex;gap:10px;margin-bottom:18px}.filters select{padding:9px 12px;border:1px solid #d8d4ca;border-radius:8px;background:#fff}.project-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(310px,1fr));gap:16px}.project-card{background:#fff;border:1px solid #e5e1d8;border-radius:12px;padding:20px;text-decoration:none;color:inherit;transition:.15s}.project-card:hover{transform:translateY(-2px);box-shadow:0 8px 24px rgba(20,45,35,.08)}.project-number{font-size:11px;color:#6b7a70;font-weight:800;letter-spacing:.08em}.project-card h2{font-size:17px;margin:7px 0 12px}.meta{display:grid;gap:7px;font-size:13px;color:#59665e}.status{display:inline-flex;border-radius:999px;padding:4px 9px;font-size:11px;font-weight:800;background:#eef4ef;color:#24543d}.money{font-size:16px;font-weight:800;color:var(--green);margin-top:14px}.modal{display:none;position:fixed;inset:0;background:rgba(0,0,0,.46);z-index:2000;align-items:center;justify-content:center;padding:16px}.modal.open{display:flex}.modal-box{background:#fff;border-radius:14px;padding:20px;width:min(1120px,100%);max-height:calc(100vh - 32px);overflow:auto}.form-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px 14px}.field{display:flex;flex-direction:column;gap:5px;min-width:0}.field.half{grid-column:span 2}.field.full{grid-column:1/-1}.field label{font-size:12px;font-weight:800}.field input,.field select,.field textarea{width:100%;box-sizing:border-box;padding:9px 11px;border:1px solid #d5d0c5;border-radius:7px;font:inherit}.member-checks{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:7px 12px;padding:10px;border:1px solid #d5d0c5;border-radius:8px;background:#fafaf7}.member-check{display:flex;align-items:center;gap:8px;font-size:12px;font-weight:600;min-width:0}.member-check input{width:16px;height:16px;flex:0 0 auto}.member-check span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.empty{padding:45px;text-align:center;background:#fff;border:1px dashed #ccc;border-radius:12px;color:#777}@media(max-width:900px){.form-grid{grid-template-columns:1fr 1fr}.field.half{grid-column:span 1}.member-checks{grid-template-columns:1fr 1fr}}@media(max-width:650px){.form-grid{grid-template-columns:1fr}.field.half,.field.full{grid-column:auto}.member-checks{grid-template-columns:1fr}}
</style>

@include('partials.header-search-styles')
<div class="app-search-header">
    <div><h1 style="margin:0 0 5px;">Projekty</h1><p style="margin:0;color:#6b7a70;">Harmonogramy, finanse, zadania, zakupy i dokumenty w jednym miejscu.</p></div>
    <div class="app-search-toolbar">
        @include('partials.workspace-view-toggle')
        @include('partials.list-search', ['serverSearch' => true, 'searchPlaceholder' => 'Szukaj: projekt, numer, firma, kierownik…'])
        @can('projects.create')<button class="btn" type="button" onclick="document.getElementById('project-modal').classList.add('open')"><i class="ti ti-plus"></i> Nowy projekt</button>@endcan
    </div>
</div>

@if(session('success'))<div style="padding:12px 15px;background:#ecfdf5;color:#166534;border-radius:8px;margin-bottom:16px;">{{ session('success') }}</div>@endif

<form class="filters" method="GET">
    <input type="hidden" name="view" value="{{ request('view') === 'list' ? 'list' : 'tiles' }}">
    <input type="hidden" name="q" value="{{ is_string(request('q')) ? request('q') : '' }}">
    <select name="status" onchange="this.form.submit()">
        <option value="">Wszystkie statusy</option>
        @foreach(['planned'=>'Planowany','active'=>'Aktywny','on_hold'=>'Wstrzymany','completed'=>'Zakończony','cancelled'=>'Anulowany'] as $value=>$label)
            <option value="{{ $value }}" {{ request('status')===$value?'selected':'' }}>{{ $label }}</option>
        @endforeach
    </select>
</form>

@if($projects->isEmpty() && $completedProjects->isEmpty())
    <div class="empty"><i class="ti ti-briefcase-off" style="font-size:36px;"></i><p>Nie ma jeszcze żadnych projektów.</p></div>
@else
@if($projects->isNotEmpty())
@include('partials.workspace-collection', ['items' => $projects, 'kind' => 'projects', 'prefix' => 'active'])
<div style="margin-top:20px;">{{ $projects->links() }}</div>
@endif
@endif

@if($completedProjects->total() > 0)
<section class="completed-projects" aria-labelledby="completed-projects-title">
    <h2 id="completed-projects-title">Projekty zakończone <span>({{ $completedProjects->total() }})</span></h2>
    @include('partials.workspace-collection', ['items' => $completedProjects, 'kind' => 'projects', 'prefix' => 'completed'])
    <div style="margin-top:16px;">{{ $completedProjects->fragment('completed-projects-title')->links() }}</div>
</section>
@endif
<style>
.completed-projects{margin-top:32px}.completed-projects h2{font-size:19px;margin:0 0 14px}.completed-projects h2 span{font-size:14px;color:#6b7a70;font-weight:500}.completed-projects-scroll{overflow-x:auto;border:1px solid #e5e1d8;border-radius:12px;background:#fff}.completed-projects-table{width:100%;border-collapse:collapse;font-size:13px}.completed-projects-table th,.completed-projects-table td{padding:13px 15px;text-align:left;border-bottom:1px solid #eceeea;vertical-align:middle}.completed-projects-table th{background:#f7f8f5;font-size:12px;color:#59665e;white-space:nowrap}.completed-projects-table tbody tr:last-child td{border-bottom:0}.completed-projects-table a{color:var(--green);text-decoration:none;font-weight:700}.completed-projects-table a:hover{text-decoration:underline}.completed-projects-table .nowrap{white-space:nowrap}
</style>

<div id="project-modal" class="modal{{ !empty($projectPrefill) ? ' open' : '' }}" onclick="if(event.target===this)this.classList.remove('open')">
    <div class="modal-box">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:18px;"><h2 style="margin:0;">Nowy projekt</h2><button type="button" onclick="document.getElementById('project-modal').classList.remove('open')" style="border:0;background:none;font-size:24px;cursor:pointer;">×</button></div>
        <form data-autosave @if(!empty($projectPrefill)) data-draft-name="project-from-offer-{{ request('from_offer') }}" @endif method="POST" action="{{ route('projects.store') }}">@csrf
            @if($sourceOffer)
            <input type="hidden" name="from_offer" value="{{$sourceOffer->id}}">
            @endif
            <div class="form-grid">
                @include('projects._new-number')
                <div class="field"><label>Nazwa projektu *</label><input name="name" value="{{ old('name', $projectPrefill['name'] ?? '') }}" required></div>
                <div class="field"><label>Firma / klient</label><select name="company_id"><option value="">Projekt wewnętrzny</option>@foreach($companies as $company)<option value="{{ $company->id }}" @selected((string) old('company_id', $projectPrefill['company_id'] ?? '') === (string) $company->id)>{{ $company->name }}</option>@endforeach</select></div>
                <div class="field"><label>Kierownik projektu *</label><select name="manager_id" required><option value="">Wybierz</option>@foreach($users as $user)<option value="{{ $user->id }}">{{ $user->name }}</option>@endforeach</select></div>
                <div class="field"><label>Status</label><select name="status"><option value="planned">Planowany</option><option value="active">Aktywny</option><option value="on_hold">Wstrzymany</option><option value="completed">Zakończony</option></select></div>
                @if($canViewFinances)<div class="field"><label>Wartość kontraktu netto</label><input type="number" step="0.01" min="0" name="contract_value" value="{{ old('contract_value', $projectPrefill['contract_value'] ?? 0) }}" required></div>@endif
                <div class="field"><label>Data rozpoczęcia</label><input type="date" name="start_date"></div><div class="field"><label>Data zakończenia</label><input type="date" name="end_date"></div>
                <div class="field half">@include('projects.partials.member-picker', ['users'=>$memberUsers, 'selectedMembers'=>old('member_ids', [])])<small>Klient musi należeć do firmy projektu. Po przypisaniu otrzyma wyłącznie podgląd harmonogramu. Pozostali użytkownicy zachowują swoje uprawnienia.</small></div>
                <div class="field half"><label>Opis</label><textarea name="description" rows="4">{{ old('description') }}</textarea></div>
                @if($sourceOffer)
                <fieldset class="field full" style="border:1px solid #d5d0c5;border-radius:8px;padding:12px">
                    <legend style="font-weight:700">Czy przepisać pozycje oferty do materiałów i usług?</legend>
                    <p style="margin:0 0 8px">Oferta: {{$sourceOffer->fullNumber()}}. Po utworzeniu projektu sprawdzisz pozycje i wybierzesz materiały lub usługi.</p>
                    @if($canImportOfferRequirements)
                    <label style="display:flex;align-items:center;gap:8px"><input style="width:auto" type="radio" name="copy_offer_requirements" value="yes" required @checked(old('copy_offer_requirements')==='yes')> Tak, przejdź do wyboru pozycji</label>
                    @else
                    <p style="margin:0 0 8px">Pobranie pozycji wymaga dostępu do cen oferty oraz cen materiałów i usług projektu.</p>
                    @endif
                    <label style="display:flex;align-items:center;gap:8px"><input style="width:auto" type="radio" name="copy_offer_requirements" value="no" required @checked(old('copy_offer_requirements')==='no')> Nie, utwórz pustą listę materiałów i usług</label>
                </fieldset>
                @endif
            </div>
            <div style="margin-top:18px;text-align:right;"><button class="btn">Utwórz projekt</button></div>
        </form>
    </div>
</div>
@if($errors->any())<script>document.addEventListener('DOMContentLoaded',()=>document.getElementById('project-modal').classList.add('open'));</script>@endif
@endsection
