@extends('layouts.app')

@section('page-title', 'CRM')

@push('styles')
<link rel="stylesheet" href="{{asset('css/crm-opportunity.css')}}?v={{filemtime(public_path('css/crm-opportunity.css'))}}">
@include('partials.header-search-styles')
<style>.table-card-header .search-box,.important-contact-tools .search-box{display:none}</style>
<style>
.crm-stats { display:grid; grid-template-columns:repeat(4,1fr); gap:14px; margin-bottom:20px; }
.crm-stat { background:#fff; border:1px solid #E5E1D8; border-radius:12px; padding:18px 20px; }
.crm-stat-num { font-size:28px; font-weight:900; color:var(--green); line-height:1; font-family:'Lato',sans-serif; }
.crm-stat-lbl { font-size:11px; color:#888; margin-top:4px; text-transform:uppercase; letter-spacing:.05em; font-family:'Manrope',sans-serif; }
.crm-stat-icon { font-size:20px; color:var(--green); margin-bottom:8px; }

.crm-tabs { display:flex; gap:0; border-bottom:2px solid #E5E1D8; margin-bottom:20px; }
.crm-tab { padding:10px 20px; font-size:13px; font-weight:600; cursor:pointer; color:#888; border-bottom:2px solid transparent; margin-bottom:-2px; font-family:'Manrope',sans-serif; text-decoration:none; display:flex; align-items:center; gap:6px; transition:color .15s; }
.crm-tab:hover { color:var(--green); }
.crm-tab.active { color:var(--green); border-bottom-color:var(--green); }
.crm-tab .tab-count { background:#F0F7F3; color:var(--green); border-radius:20px; font-size:10px; font-weight:700; padding:1px 7px; }
.crm-tab.archive-tab .tab-count { background:#FEF3C7; color:#92400E; }

.table-card { background:#fff; border:1px solid #E5E1D8; border-radius:12px; overflow:hidden; }
.table-card-header { display:flex; align-items:center; justify-content:space-between; padding:14px 18px; background:#FAFAF6; border-bottom:1px solid #F0EDE6; }
.table-card-title { font-family:'Manrope',sans-serif; font-size:14px; font-weight:700; color:#1A1A1A; }

.crm-table { width:100%; border-collapse:collapse; font-family:'Lato',sans-serif; font-size:13px; }
.crm-table th { padding:9px 14px; text-align:left; font-size:11px; font-weight:700; color:#888; text-transform:uppercase; letter-spacing:.05em; border-bottom:1px solid #F0EDE6; background:#FAFAF6; cursor:pointer; user-select:none; white-space:nowrap; font-family:'Manrope',sans-serif; }
.crm-table th:hover { color:var(--green); }
.crm-table td { padding:12px 14px; border-bottom:1px solid #F7F5F0; color:#1A1A1A; vertical-align:middle; }
.crm-table tr:last-child td { border-bottom:none; }
.crm-table tr:hover td { background:#FAFAF6; }

.badge { display:inline-block; padding:3px 9px; border-radius:20px; font-size:11px; font-weight:700; font-family:'Manrope',sans-serif; }
.badge-green  { background:#DCFCE7; color:#166534; }
.badge-amber  { background:#FEF3C7; color:#92400E; }
.badge-blue   { background:#DBEAFE; color:#1D4ED8; }
.badge-red    { background:#FEE2E2; color:#B91C1C; }
.badge-gray   { background:#F3F4F6; color:#4B5563; }
.badge-purple { background:#EDE9FE; color:#5B21B6; }

.btn-primary { display:inline-flex; align-items:center; gap:6px; background:var(--green); color:#F5F0E8; border:none; border-radius:8px; padding:8px 16px; font-family:'Manrope',sans-serif; font-size:13px; font-weight:700; cursor:pointer; text-decoration:none; transition:background .15s; }
.btn-primary:hover { background:#143d2d; color:#F5F0E8; }
.btn-secondary { display:inline-flex; align-items:center; gap:6px; background:#fff; color:#333; border:1px solid #D0CCC0; border-radius:8px; padding:7px 14px; font-family:'Manrope',sans-serif; font-size:13px; font-weight:600; cursor:pointer; text-decoration:none; transition:background .15s; }
.btn-secondary:hover { background:#F4F1EA; }

.btn-icon { display:inline-flex; align-items:center; justify-content:center; width:30px; height:30px; border-radius:7px; border:none; cursor:pointer; font-size:15px; transition:background .12s; }
.btn-icon-view   { background:#F0F7F3; color:var(--green); }
.btn-icon-edit   { background:#EFF6FF; color:#1D4ED8; }
.btn-icon-archive{ background:#FEF3C7; color:#92400E; }
.btn-icon-delete { background:#FEE2E2; color:#B91C1C; }
.btn-icon-restore{ background:#DCFCE7; color:#166534; }

.search-box { position:relative; }
.search-box input { font-size:12px; padding:6px 10px 6px 30px; border-radius:6px; border:1px solid #D0CCC0; outline:none; width:200px; font-family:'Lato',sans-serif; }
.search-box input:focus { border-color:var(--green); }
.search-box i { position:absolute; left:8px; top:50%; transform:translateY(-50%); color:#aaa; font-size:15px; }

.toggle-wrap { width:36px; height:20px; border-radius:10px; position:relative; cursor:pointer; transition:background .2s; border:none; padding:0; }
.toggle-wrap .knob { position:absolute; top:3px; width:14px; height:14px; background:#fff; border-radius:50%; transition:left .2s; }

/* Pipeline */
.funnel-stage { display:flex; align-items:stretch; gap:0; margin-bottom:3px; }
.funnel-label { width:120px; flex-shrink:0; display:flex; align-items:center; padding-right:12px; }
.funnel-bar { flex:1; border-radius:8px; padding:10px 12px; min-height:56px; }
.opp-card { background:#fff; border:1px solid #E5E1D8; border-radius:8px; padding:10px 12px; }
.opp-card.overdue { background:#FEE2E2; border-color:#FCA5A5; }
.opp-card.overdue .opp-card-title { color:#991B1B; }
.opp-card-deadline { display:flex;align-items:center;gap:4px;margin-top:5px;color:#B91C1C;font-size:10px;font-weight:800; }
.opp-card-title { font-size:12px; font-weight:700; color:#1A1A1A; margin-bottom:2px; font-family:'Manrope',sans-serif; }
.opp-card-sub { font-size:11px; color:#888; }
.opp-card-val { font-size:12px; font-weight:700; color:var(--green); margin-top:4px; font-family:'Lato',sans-serif; }

/* Task tables */
.task-table-wrap { border-radius:12px; overflow:hidden; margin-bottom:16px; background:#fff; border:1px solid #E5E1D8; }
.task-table-wrap.mine { border-left:4px solid var(--green); }
.task-table-wrap.team { border-left:4px solid #94A3B8; }
.task-hdr { display:flex; align-items:center; justify-content:space-between; padding:12px 18px; border-bottom:1px solid #F0EDE6; }
.task-hdr.mine { background:#F0F7F3; }
.task-hdr.team { background:#F8FAFC; }

.archive-info { background:#FEF3C7; border:1px solid #FCD34D; border-radius:8px; padding:10px 16px; margin-bottom:16px; font-size:13px; color:#92400E; display:flex; align-items:center; gap:8px; }
.important-contacts-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:14px}.important-contact-card{background:#fff;border:1px solid #E5E1D8;border-radius:12px;padding:17px;display:flex;flex-direction:column;gap:11px}.important-contact-head{display:flex;justify-content:space-between;gap:10px}.important-contact-name{font:800 15px 'Manrope',sans-serif;color:#1A1A1A}.important-contact-company{font-size:12px;color:var(--green);font-weight:700;margin-top:3px}.important-contact-role{font-size:11px;color:#758078}.important-contact-help{background:#F0F7F3;border-left:3px solid var(--green);border-radius:7px;padding:10px 11px;font-size:12px;line-height:1.5}.important-contact-help strong{display:block;color:var(--green);font-size:10px;text-transform:uppercase;margin-bottom:3px}.important-contact-activity{font-size:12px;color:#525E57;line-height:1.5}.important-contact-links{display:flex;gap:7px;flex-wrap:wrap;margin-top:auto}.important-contact-links a{font-size:11px;color:#1D4ED8;text-decoration:none}.important-contact-empty{grid-column:1/-1;padding:45px;text-align:center;color:#888;background:#fff;border:1px dashed #D0CCC0;border-radius:12px}.contact-modal-field label{display:block;font:700 11px 'Manrope',sans-serif;color:#555;margin-bottom:4px}.contact-modal-field input,.contact-modal-field textarea{width:100%;box-sizing:border-box;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font:13px 'Lato',sans-serif;outline:none}.contact-modal-field textarea{resize:vertical}

@media(max-width:900px) { .crm-stats { grid-template-columns:repeat(2,1fr); } }
@media(max-width:640px) {
    .crm-stats { grid-template-columns:1fr; }
    .crm-tabs { overflow-x:auto; scrollbar-width:thin; }
    .crm-tab { flex:0 0 auto; padding:10px 14px; }
    .table-card-header, .task-hdr { align-items:flex-start; flex-wrap:wrap; gap:10px; }
    .table-card-header .search-box { width:100%; }
    .search-box input { width:100%; }
    .crm-table { min-width:680px; }
    .funnel-stage { display:block; margin-bottom:10px; }
    .funnel-label { width:auto; padding:0 0 6px; }
    .funnel-bar .opp-card { width:100% !important; max-width:none !important; }
    div[style*="grid-template-columns:repeat(3,1fr)"] { grid-template-columns:1fr !important; }
}
</style>
@endpush

@section('content')
@php
    $userId = auth()->id();

    $stageMeta = [
        'new_lead'    => ['label'=>'Nowy lead',   'color'=>'#EDE9FE','text'=>'#5B21B6','border'=>'#C4B5FD','dot'=>'#7C3AED'],
        'contact'     => ['label'=>'Kontakt',      'color'=>'#DBEAFE','text'=>'#1D4ED8','border'=>'#93C5FD','dot'=>'#2563EB'],
        'offer'       => ['label'=>'Oferta',       'color'=>'#FEF3C7','text'=>'#92400E','border'=>'#FCD34D','dot'=>'#D97706'],
        'negotiation' => ['label'=>'Negocjacje',   'color'=>'#FFEDD5','text'=>'#9A3412','border'=>'#FDBA74','dot'=>'#EA580C'],
        'realization' => ['label'=>'Realizacja',   'color'=>'#DCFCE7','text'=>'#166534','border'=>'#86EFAC','dot'=>'#16A34A'],
        'won'         => ['label'=>'Wygrana',      'color'=>'#D1FAE5','text'=>'#065F46','border'=>'#6EE7B7','dot'=>'#059669'],
        'lost'        => ['label'=>'Przegrana',    'color'=>'#FEE2E2','text'=>'#B91C1C','border'=>'#FCA5A5','dot'=>'#DC2626'],
        'rejected'    => ['label'=>'Odrzucona',    'color'=>'#F3F4F6','text'=>'#4B5563','border'=>'#D1D5DB','dot'=>'#6B7280'],
    ];
    $funnelStages = ['new_lead','contact','offer','negotiation','realization'];
    $endStages    = ['won','lost','rejected'];
    $offerStatusLabels = ['w_toku' => 'W toku', 'wygrana' => 'Wygrana', 'przegrana' => 'Przegrana', 'zarchiwizowana' => 'Archiwalna'];

    // $myTasks przychodzi już gotowe z kontrolera (Task::forUser()) — tylko zadania przypisane do mnie
    $otherTasks = $tasks->filter(fn($t) => $t->assigned_to != $userId);

    $priorityMeta = [
        'high'   => ['label'=>'Wysoki',  'class'=>'badge-red'],
        'medium' => ['label'=>'Średni',  'class'=>'badge-amber'],
        'low'    => ['label'=>'Niski',   'class'=>'badge-gray'],
    ];
    $statusMeta = [
        'todo'        => ['label'=>'Do zrobienia', 'class'=>'badge-gray'],
        'in_progress' => ['label'=>'W toku',       'class'=>'badge-blue'],
        'done'        => ['label'=>'Zrobione',     'class'=>'badge-green'],
    ];
@endphp

{{-- HEADER --}}
<div class="app-search-header">
    <h1 style="font-family:'Manrope',sans-serif;font-size:22px;font-weight:700;color:var(--green);margin:0;">
        <i class="ti ti-users"></i> CRM
    </h1>
    <div class="app-search-toolbar">
        @if($currentTab !== 'pipeline')
            @include('partials.list-search', ['searchId' => 'crm-list-search', 'searchTargets' => '.table-card tbody tr, .task-table-wrap tbody tr, .important-contact-card', 'searchPlaceholder' => 'Szukaj: firma, osoba, zadanie…'])
        @endif
        @if($currentTab === 'pipeline')
            <div class="app-header-search">
                <i class="ti ti-search" aria-hidden="true"></i>
                <input type="search" id="pipeline-search" autocomplete="off" aria-label="Szukaj w lejku sprzedaży" placeholder="Szukaj: szansa, firma, oferta, osoba…">
                <div id="pipeline-search-result" class="app-header-search-result" aria-live="polite"></div>
            </div>
            <button onclick="const modal = document.getElementById('modal-opp'); modal.querySelector('[name=company_id]').dispatchEvent(new Event('crm-company-reset')); modal.style.display='flex'" class="btn-primary">
                <i class="ti ti-plus"></i> Nowa szansa
            </button>
        @elseif($currentTab === 'tasks' && $canManageOwnTasks)
            <button onclick="document.getElementById('modal-task').style.display='flex'" class="btn-primary">
                <i class="ti ti-plus"></i> Nowe zadanie
            </button>
        @elseif($currentTab === 'contacts' && $canManageContacts)
            <button type="button" onclick="openImportantContactModal()" class="btn-primary">
                <i class="ti ti-user-plus"></i> Nowy ważny kontakt
            </button>
        @else
            <a href="{{ route('dashboard') }}" class="btn-primary">
                <i class="ti ti-plus"></i> Dodaj firmę
            </a>
        @endif
    </div>
</div>

@if(session('success'))
    <div style="background:#F0FDF4;border:1px solid #86EFAC;color:#166534;border-radius:8px;padding:11px 16px;margin-bottom:14px;font-size:13px;display:flex;align-items:center;gap:10px;">
        <i class="ti ti-circle-check"></i> {{ session('success') }}
    </div>
@endif
@if(session('error'))
    <div style="background:#FEF2F2;border:1px solid #FCA5A5;color:#B91C1C;border-radius:8px;padding:11px 16px;margin-bottom:14px;font-size:13px;display:flex;align-items:center;gap:10px;">
        <i class="ti ti-alert-circle"></i> {{ session('error') }}
    </div>
@endif

{{-- STATS --}}
<div class="crm-stats">
    <div class="crm-stat">
        <div class="crm-stat-icon"><i class="ti ti-building"></i></div>
        <div class="crm-stat-num">{{ $stats['active_companies'] }}</div>
        <div class="crm-stat-lbl">Aktywne firmy</div>
    </div>
    <div class="crm-stat">
        <div class="crm-stat-icon"><i class="ti ti-layout-dashboard"></i></div>
        <div class="crm-stat-num">{{ $stats['dashboard_companies'] }}</div>
        <div class="crm-stat-lbl">W dashboardzie</div>
    </div>
    <div class="crm-stat">
        <div class="crm-stat-icon"><i class="ti ti-target"></i></div>
        <div class="crm-stat-num">{{ $stats['active_opps'] }}</div>
        <div class="crm-stat-lbl">Aktywne szanse</div>
    </div>
    <div class="crm-stat">
        <div class="crm-stat-icon"><i class="ti ti-checklist"></i></div>
        <div class="crm-stat-num">{{ $stats['open_tasks'] }}</div>
        <div class="crm-stat-lbl">Otwarte zadania</div>
    </div>
</div>

{{-- TABS --}}
<div class="crm-tabs">
    @if($canViewCrmData)
    <a href="{{ route('crm.index', ['tab'=>'companies']) }}" class="crm-tab {{ $currentTab==='companies'?'active':'' }}">
        <i class="ti ti-building"></i> Firmy
        <span class="tab-count">{{ $stats['active_companies'] }}</span>
    </a>
    <a href="{{ route('crm.index', ['tab'=>'pipeline']) }}" class="crm-tab {{ $currentTab==='pipeline'?'active':'' }}">
        <i class="ti ti-target"></i> Szanse
        <span class="tab-count">{{ $stats['active_opps'] }}</span>
    </a>
    @endif
    @if($canManageOwnTasks)
    <a href="{{ route('crm.index', ['tab'=>'tasks']) }}" class="crm-tab {{ $currentTab==='tasks'?'active':'' }}">
        <i class="ti ti-checklist"></i> Zadania
        <span class="tab-count">{{ $stats['open_tasks'] }}</span>
    </a>
    @endif
    @if($canViewCrmData)
    <a href="{{ route('crm.index', ['tab'=>'suppliers']) }}" class="crm-tab {{ $currentTab==='suppliers'?'active':'' }}">
        <i class="ti ti-truck-delivery"></i> Dostawcy
        <span class="tab-count">{{ $stats['active_suppliers'] }}</span>
    </a>
    <a href="{{ route('crm.index', ['tab'=>'contacts']) }}" class="crm-tab {{ $currentTab==='contacts'?'active':'' }}">
        <i class="ti ti-address-book"></i> Ważne kontakty
        <span class="tab-count">{{ $stats['important_contacts'] }}</span>
    </a>
    @endif
    @if($canManageTeamTasks)
        <a href="{{ route('crm.index', ['tab'=>'trash']) }}" class="crm-tab {{ $currentTab==='trash'?'active':'' }}">
            <i class="ti ti-archive"></i> Archiwum zadań
            <span class="tab-count">{{ $trashTasksCount }}</span>
        </a>
    @endif
    @if($auditsEnabled)
        <a href="{{ route('crm.index', ['tab'=>'audits']) }}" class="crm-tab {{ $currentTab==='audits'?'active':'' }}">
            <i class="ti ti-clipboard-check"></i> Audyty
            <span class="tab-count">{{ $stats['active_audits'] }}</span>
        </a>
    @endif
    @if($canViewCrmData)<a href="{{ route('crm.index', ['tab'=>'archive']) }}" class="crm-tab archive-tab {{ $currentTab==='archive'?'active':'' }}">
        <i class="ti ti-archive"></i> Archiwum
        <span class="tab-count">{{ $archivedCompanies->count() }}</span>
    </a>@endif
</div>

{{-- ═══ TAB: FIRMY ═══ --}}
@if($currentTab === 'companies')
<div class="table-card">
    <div class="table-card-header">
        <div class="table-card-title"><i class="ti ti-building" style="color:var(--green);margin-right:6px;"></i> Aktywne firmy ({{ $companies->count() }})</div>
        <div style="display:flex;gap:8px;align-items:center;">
            <div class="search-box">
                <i class="ti ti-search"></i>
                <input type="text" id="search-companies" placeholder="Szukaj firmy..." oninput="filterTable('companies-tbody', this.value, [0,1,2])">
            </div>
            <select id="filter-dashboard" onchange="filterDashboard()" style="font-size:12px;padding:6px 10px;border-radius:6px;border:1px solid #D0CCC0;outline:none;">
                <option value="all">Wszystkie</option>
                <option value="yes">W dashboardzie</option>
                <option value="no">Bez dashboardu</option>
            </select>
        </div>
    </div>
    <div style="overflow-x:auto;">
        <table class="crm-table">
            <thead>
                <tr>
                    <th onclick="sortTable('companies-tbody',0)">Firma <span class="sort-icon">⇅</span></th>
                    <th onclick="sortTable('companies-tbody',1)">NIP <span class="sort-icon">⇅</span></th>
                    <th onclick="sortTable('companies-tbody',2)">Miasto <span class="sort-icon">⇅</span></th>
                    <th>Dashboard</th>
                    <th onclick="sortTable('companies-tbody',4,true)">Oferty <span class="sort-icon">⇅</span></th>
                    @if($auditsEnabled)
                        <th onclick="sortTable('companies-tbody',5,true)">Audyty <span class="sort-icon">⇅</span></th>
                    @endif
                    <th style="text-align:center;">Akcje</th>
                </tr>
            </thead>
            <tbody id="companies-tbody">
                @foreach($companies as $company)
                <tr data-dashboard="{{ $company->show_in_dashboard ? 'yes' : 'no' }}">
                    <td>
                        <a href="{{ route('companies.show', $company) }}" style="font-weight:700;color:var(--green);text-decoration:none;">{{ $company->name }}</a>
                    </td>
                    <td style="color:#888;font-size:12px;">{{ $company->nip ?? '—' }}</td>
                    <td style="color:#888;">{{ $company->city ?? '—' }}</td>
                    <td>
                        <button class="toggle-wrap" id="toggle-{{ $company->id }}"
                            onclick="toggleDashboard({{ $company->id }}, this)"
                            style="background:{{ $company->show_in_dashboard ? 'var(--green)' : '#D1D5DB' }};"
                            title="{{ $company->show_in_dashboard ? 'Widoczna w dashboardzie' : 'Niewidoczna w dashboardzie' }}">
                            <span class="knob" style="left:{{ $company->show_in_dashboard ? '19px' : '3px' }};"></span>
                        </button>
                    </td>
                    <td>{{ $company->offers_count }}</td>
                    @if($auditsEnabled)
                        <td>{{ $company->audits_count }}</td>
                    @endif
                    <td style="text-align:center;">
                        <div style="display:flex;gap:4px;justify-content:center;">
                            <a href="{{ route('companies.show', $company) }}" class="btn-icon btn-icon-view" title="Podgląd">
                                <i class="ti ti-eye"></i>
                            </a>
                            <button type="button" class="btn-icon" title="Edytuj" style="background:#EFF6FF;color:#1D4ED8;border:1px solid #BFDBFE;" onclick="openEditCompanyModal({{ $company->id }}, '{{ addslashes($company->name) }}', '{{ addslashes($company->nip ?? '') }}', '{{ addslashes($company->email ?? '') }}', '{{ addslashes($company->phone ?? '') }}', '{{ addslashes($company->address ?? '') }}', '{{ addslashes($company->city ?? '') }}', '{{ addslashes($company->source ?? '') }}', '{{ addslashes($company->notes ?? '') }}', '{{$company->company_type}}', @js($company->postcode))">
                                <i class="ti ti-pencil"></i>
                            </button>
                            @if($company->offers->count() > 0 || $company->audits->count() > 0)
                                <form method="POST" action="{{ route('crm.companies.archive', $company) }}" style="display:inline;">
                                    @csrf @method('PATCH')
                                    <button type="submit" class="btn-icon btn-icon-archive" title="Archiwizuj"
                                        onclick="return confirm('Firma ma dane — zostanie zarchiwizowana. Kontynuować?')">
                                        <i class="ti ti-archive"></i>
                                    </button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('crm.companies.destroy', $company) }}" style="display:inline;">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn-icon btn-icon-delete" title="Usuń"
                                        onclick="return confirm('Czy na pewno usunąć firmę {{ addslashes($company->name) }}?')">
                                        <i class="ti ti-trash"></i>
                                    </button>
                                </form>
                            @endif
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

{{-- ═══ TAB: DOSTAWCY ═══ --}}
@if($currentTab === 'suppliers')
<div class="table-card">
    <div class="table-card-header"><div class="table-card-title"><i class="ti ti-truck-delivery" style="color:var(--green);margin-right:6px"></i> Dostawcy ({{$suppliers->count()}})</div><div style="display:flex;gap:8px;align-items:center"><div class="search-box"><i class="ti ti-search"></i><input type="text" placeholder="Szukaj dostawcy…" oninput="filterTable('suppliers-tbody',this.value,[0,1,2,3])"></div><a href="{{route('suppliers.index')}}" class="btn-secondary">Pełny widok</a></div></div>
    <div style="overflow-x:auto"><table class="crm-table"><thead><tr><th>Dostawca</th><th>Miasto</th><th>Zakres dostaw</th><th>Materiały</th><th>Projekty</th><th></th></tr></thead><tbody id="suppliers-tbody">@forelse($suppliers as $supplier)<tr><td><a href="{{route('suppliers.show',$supplier)}}" style="font-weight:800;color:var(--green);text-decoration:none">{{$supplier->name}}</a><br><small>NIP {{$supplier->nip ?: '—'}}</small></td><td>{{$supplier->city ?: '—'}}</td><td>{{str($supplier->supplier_capabilities ?: '—')->limit(80)}}</td><td>{{str($supplier->supplier_materials ?: '—')->limit(80)}}</td><td>{{$supplier->supplierRequirements->pluck('project_id')->merge($supplier->supplierFinancialEntries->pluck('project_id'))->filter()->unique()->count()}}</td><td><a class="btn-icon btn-icon-view" href="{{route('suppliers.show',$supplier)}}"><i class="ti ti-eye"></i></a> @include('suppliers._delete-button')</td></tr>@empty<tr><td colspan="6" style="padding:35px;text-align:center;color:#888">Brak dostawców. Dodając firmę wybierz typ „Dostawca”.</td></tr>@endforelse</tbody></table></div>
</div>
@endif
@if($errors->importantContact->any())
    <div style="background:#FEF2F2;border:1px solid #FCA5A5;color:#B91C1C;border-radius:8px;padding:11px 16px;margin-bottom:14px;font-size:13px;display:flex;align-items:center;gap:10px;"><i class="ti ti-alert-circle"></i> {{ $errors->importantContact->first() }}</div>
@endif

{{-- ═══ TAB: WAŻNE KONTAKTY ═══ --}}
@if($currentTab === 'contacts')
<div class="table-card-header" style="border:1px solid #E5E1D8;border-radius:12px;margin-bottom:14px">
    <div><div class="table-card-title"><i class="ti ti-address-book" style="color:var(--green);margin-right:6px"></i> Ważne kontakty ({{$importantContacts->count()}})</div><div style="font-size:11px;color:#758078;margin-top:3px">Osoby, których wiedza, kontakty lub doświadczenie mogą pomóc w realizacji projektów i sprzedaży.</div></div>
    <div class="search-box"><i class="ti ti-search"></i><input type="search" id="important-contact-search" placeholder="Szukaj osoby, firmy, specjalizacji…"></div>
</div>
<div class="important-contacts-grid" id="important-contacts-grid">
    @forelse($importantContacts as $contact)
    <article class="important-contact-card" data-important-contact-search="{{collect([$contact->fullName(),$contact->company_name,$contact->position,$contact->specialization,$contact->activity_description,$contact->help_description,$contact->email,$contact->phone,$contact->notes])->filter()->implode(' ')}}">
        <div class="important-contact-head"><div><div class="important-contact-name">{{$contact->fullName()}}</div><div class="important-contact-company">{{$contact->company_name ?: 'Bez wskazanej firmy'}}</div><div class="important-contact-role">{{collect([$contact->position,$contact->specialization])->filter()->implode(' · ') ?: 'Brak stanowiska i specjalizacji'}}</div></div>
            @if($canManageContacts)<div style="display:flex;gap:4px"><button type="button" class="btn-icon btn-icon-edit" title="Edytuj" onclick="openImportantContactModal(@js($contact))"><i class="ti ti-pencil"></i></button><form method="POST" action="{{route('crm.important-contacts.destroy',$contact)}}" onsubmit="return confirm('Usunąć ten ważny kontakt?')">@csrf @method('DELETE')<button class="btn-icon btn-icon-delete" title="Usuń"><i class="ti ti-trash"></i></button></form></div>@endif
        </div>
        @if($contact->activity_description)<div class="important-contact-activity"><strong>Czym się zajmuje:</strong><br>{{$contact->activity_description}}</div>@endif
        <div class="important-contact-help"><strong>W czym może pomóc</strong>{{$contact->help_description}}</div>
        @if($contact->notes)<div class="important-contact-activity"><strong>Notatki:</strong> {{$contact->notes}}</div>@endif
        <div class="important-contact-links">@if($contact->phone)<a href="tel:{{$contact->phone}}"><i class="ti ti-phone"></i> {{$contact->phone}}</a>@endif @if($contact->email)<a href="mailto:{{$contact->email}}"><i class="ti ti-mail"></i> {{$contact->email}}</a>@endif @if($contact->linkedin_url)<a href="{{$contact->linkedin_url}}" target="_blank" rel="noopener"><i class="ti ti-brand-linkedin"></i> LinkedIn</a>@endif</div>
    </article>
    @empty
    <div class="important-contact-empty"><i class="ti ti-address-book-off" style="font-size:38px"></i><p>Nie dodano jeszcze żadnych ważnych kontaktów.</p></div>
    @endforelse
</div>
<div class="important-contact-empty" id="important-contact-search-empty" hidden>Nie znaleziono pasujących kontaktów.</div>
@endif

{{-- ═══ TAB: PIPELINE ═══ --}}
@if($currentTab === 'pipeline')
<script type="module" src="{{ asset('js/crm-pipeline-search.js') }}?v=1"></script>
<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">
    <div style="font-size:13px;color:#888;">
        Pipeline: <strong data-pipeline-total style="color:var(--green);">{{ number_format($opportunities->whereNotIn('stage',['won','lost','rejected'])->sum('value'), 2, ',', ' ') }} zł</strong>
    </div>
    <a href="{{ route('crm.index', array_filter(['tab' => 'pipeline', 'related_to_me' => request()->boolean('related_to_me') ? null : 1])) }}" class="{{ request()->boolean('related_to_me') ? 'btn-primary' : 'btn-secondary' }}">
        <i class="ti ti-user-check"></i> Leady związane ze mną
    </a>
</div>

{{-- Lejek --}}
<div style="margin-bottom:20px;">
    @foreach($funnelStages as $stageKey)
    @php
        $meta = $stageMeta[$stageKey];
        $stageOpps = $opportunities->where('stage', $stageKey);
        $activeTotal = $opportunities->whereNotIn('stage',['won','lost','rejected'])->count();
        $pct = $activeTotal > 0 ? round($stageOpps->count() / $activeTotal * 100) : 0;
    @endphp
    <div class="funnel-stage">
        <div class="funnel-label">
            <div style="display:flex;align-items:center;gap:6px;">
                <div style="width:8px;height:8px;border-radius:50%;background:{{ $meta['dot'] }};flex-shrink:0;"></div>
                <span style="font-size:12px;font-weight:700;color:{{ $meta['text'] }};font-family:'Manrope',sans-serif;">{{ $meta['label'] }}</span>
            </div>
        </div>
        <div class="funnel-bar" style="background:{{ $meta['color'] }};border:1px solid {{ $meta['border'] }};">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:{{ $stageOpps->count() > 0 ? '8px' : '0' }};">
                <span data-pipeline-summary="{{ $stageKey }}" style="font-size:11px;font-weight:600;color:{{ $meta['text'] }};">{{ $stageOpps->count() }} szans · {{ $pct }}%</span>
                <span data-pipeline-sum="{{ $stageKey }}" style="font-size:11px;font-weight:700;color:{{ $meta['text'] }};">{{ number_format($stageOpps->sum('value'), 2, ',', ' ') }} zł</span>
            </div>
            @if($stageOpps->count() > 0)
            <div style="display:flex;flex-wrap:wrap;gap:8px;">
                @foreach($stageOpps as $opp)
                @php $isOverdue = $opp->expected_close_date && $opp->expected_close_date->isBefore(today()); @endphp
                <div data-pipeline-card="{{ $opp->id }}" class="opp-card {{ $isOverdue ? 'overdue' : '' }}" @if($isOverdue)data-overdue="true"@endif style="width:calc(33.33% - 6px);min-width:160px;max-width:240px;border-left:3px solid {{ $isOverdue ? '#DC2626' : $meta['dot'] }};cursor:pointer;"
                    onclick="openOpportunity({{ $opp->id }}, @js($opp->title), {{ $opp->company_id ?? 'null' }}, '{{ $opp->stage }}', {{ $opp->value ?? 'null' }}, '{{ $opp->expected_close_date?->format('Y-m-d') ?? '' }}', {{ $opp->assigned_to ?? 'null' }}, @js($opp->description ?? ''), @js($opp->notes ?? ''), @js($opp->company ? route('companies.show', $opp->company) : null), @js($opp->relatedUsers->pluck('id')->values()), @js($opp->tasks->map(fn($task) => ['archived' => $task->trashed(), 'title' => $task->title, 'assigned' => $task->assignedUser?->name, 'due_date' => $task->due_date?->format('d.m.Y'), 'status' => $statusMeta[$task->status]['label'] ?? $task->status])))">
                    <div class="opp-card-title">{{ $opp->title }}</div>
                    @if($opp->company)
                        <a href="{{ route('companies.show', $opp->company) }}" class="opp-card-sub" onclick="event.stopPropagation()" style="display:inline-flex;align-items:center;gap:3px;color:var(--green);text-decoration:none;font-weight:600;">
                            <i class="ti ti-building"></i> {{ $opp->company->name }}
                        </a>
                    @else
                        <div class="opp-card-sub">bez klienta</div>
                    @endif
                    @if($isOverdue)<div class="opp-card-deadline"><i class="ti ti-alert-triangle"></i> Termin minął {{ $opp->expected_close_date->format('d.m.Y') }}</div>@endif
                    @if($opp->offers->isNotEmpty())
                        <div style="margin-top:6px;display:flex;flex-direction:column;gap:3px;">
                            @foreach($opp->offers as $offer)
                                <a href="{{ route('offers.show', $offer) }}" onclick="event.stopPropagation()" style="font-size:10px;color:#555;text-decoration:none;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="{{ $offer->fullNumber() }}">
                                    <i class="ti ti-file-text" style="color:#D97706;"></i> {{ $offer->fullNumber() }} · {{ $offerStatusLabels[$offer->status] ?? $offer->status }}
                                </a>
                            @endforeach
                        </div>
                    @endif
                    @if($canManageCrm || auth()->user()->can('crm.leads.manage'))
                        <div style="display:flex;gap:5px;margin-top:8px;" onclick="event.stopPropagation()">
                            @if($canManageCrm)
                            @if($opp->company_id)
                            <button type="button" onclick="openAttachOffer({{ $opp->id }}, {{ $opp->company_id }}, '{{ addslashes($opp->title) }}')" style="background:#fff;color:var(--green);border:1px solid #94C4B0;border-radius:5px;padding:4px 6px;font-size:11px;cursor:pointer;" title="Przypnij istniejącą ofertę">
                                <i class="ti ti-link"></i>
                            </button>
                            @endif
                            <form method="POST" action="{{ route('crm.opportunities.duplicate', $opp) }}" onsubmit="return confirm('Utworzyć kopię tej szansy?')" style="display:inline;">
                                @csrf
                                <button type="submit" style="background:#fff;color:var(--green);border:1px solid #94C4B0;border-radius:5px;padding:4px 6px;font-size:11px;cursor:pointer;" title="Kopiuj szansę">
                                    <i class="ti ti-copy"></i>
                                </button>
                            </form>
                            @endif
                            @include('crm.delete-opportunity')
                        </div>
                    @endif
                    @if($opp->value)
                    <div class="opp-card-val">{{ number_format($opp->value, 2, ',', ' ') }} zł</div>
                    @endif
                    @if($opp->relatedUsers->isNotEmpty())
                        <div class="opp-card-sub" style="margin-top:5px"><i class="ti ti-users"></i> {{ $opp->relatedUsers->pluck('name')->join(', ') }}</div>
                    @endif
                </div>
                @endforeach
            </div>
            @else
            <div style="font-size:11px;color:{{ $meta['text'] }};opacity:.5;font-style:italic;">Brak szans w tym etapie</div>
            @endif
        </div>
    </div>
    @if(!$loop->last)<div style="width:2px;height:4px;background:#D1D5DB;margin-left:116px;"></div>@endif
    @endforeach
</div>

{{-- Zakończone --}}
<div style="border-top:2px dashed #D1D5DB;padding-top:14px;margin-bottom:24px;">
    <div style="font-size:11px;font-weight:700;color:#888;text-transform:uppercase;letter-spacing:.06em;margin-bottom:10px;font-family:'Manrope',sans-serif;">Zakończone</div>
    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;">
        @foreach($endStages as $stageKey)
        @php $meta = $stageMeta[$stageKey]; $stageOpps = $opportunities->where('stage',$stageKey); @endphp
        <div style="background:{{ $meta['color'] }};border:1px solid {{ $meta['border'] }};border-radius:8px;padding:10px 12px;">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:{{ $stageOpps->count() > 0 ? '8px' : '0' }};">
                <div style="display:flex;align-items:center;gap:6px;">
                    <div style="width:8px;height:8px;border-radius:50%;background:{{ $meta['dot'] }};"></div>
                    <span style="font-size:12px;font-weight:700;color:{{ $meta['text'] }};font-family:'Manrope',sans-serif;">{{ $meta['label'] }}</span>
                </div>
                <span data-pipeline-count="{{ $stageKey }}" style="font-size:11px;font-weight:600;color:{{ $meta['text'] }};">{{ $stageOpps->count() }}</span>
            </div>
            @foreach($stageOpps as $opp)
            <div data-pipeline-card="{{ $opp->id }}" class="opp-card" style="border-left:3px solid {{ $meta['dot'] }};margin-bottom:6px;cursor:pointer;"
                onclick="openOpportunity({{ $opp->id }}, @js($opp->title), {{ $opp->company_id ?? 'null' }}, '{{ $opp->stage }}', {{ $opp->value ?? 'null' }}, '{{ $opp->expected_close_date?->format('Y-m-d') ?? '' }}', {{ $opp->assigned_to ?? 'null' }}, @js($opp->description ?? ''), @js($opp->notes ?? ''), @js($opp->company ? route('companies.show', $opp->company) : null), @js($opp->relatedUsers->pluck('id')->values()), @js($opp->tasks->map(fn($task) => ['archived' => $task->trashed(), 'title' => $task->title, 'assigned' => $task->assignedUser?->name, 'due_date' => $task->due_date?->format('d.m.Y'), 'status' => $statusMeta[$task->status]['label'] ?? $task->status])))">
                <div class="opp-card-title">{{ $opp->title }}</div>
                <div class="opp-card-sub">{{ $opp->company?->name ?? 'bez klienta' }}</div>
            </div>
            @endforeach
            @if($stageOpps->count() === 0)<div style="font-size:11px;color:{{ $meta['text'] }};opacity:.5;font-style:italic;">Brak</div>@endif
        </div>
        @endforeach
    </div>
</div>

{{-- Tabela szans --}}
<div class="table-card">
    <div class="table-card-header">
        <div class="table-card-title"><i class="ti ti-target" style="color:var(--green);margin-right:6px;"></i> Wszystkie szanse (<span data-pipeline-matches>{{ $opportunities->count() }}</span>)</div>
    </div>
    <div style="overflow-x:auto;">
        <table class="crm-table">
            <thead>
                <tr>
                    <th onclick="sortTable('opps-tbody',0)">Szansa <span class="sort-icon">⇅</span></th>
                    <th onclick="sortTable('opps-tbody',1)">Firma <span class="sort-icon">⇅</span></th>
                    <th onclick="sortTable('opps-tbody',2)">Etap <span class="sort-icon">⇅</span></th>
                    <th onclick="sortTable('opps-tbody',3,true)">Wartość <span class="sort-icon">⇅</span></th>
                    <th>Przypisany</th>
                    <th style="text-align:center;">Akcje</th>
                </tr>
            </thead>
            <tbody id="opps-tbody">
                @foreach($opportunities as $opp)
                @php $meta = $stageMeta[$opp->stage] ?? $stageMeta['new_lead']; @endphp
                <tr data-pipeline-id="{{ $opp->id }}" data-pipeline-stage="{{ $opp->stage }}" data-pipeline-value="{{ $opp->value ?? 0 }}" data-pipeline-search="{{ collect([$opp->title, $opp->company?->name, $opp->company?->nip, $opp->assignedUser?->name, $opp->relatedUsers->pluck('name')->join(' '), $opp->offers->map(fn($offer) => $offer->fullNumber())->join(' ')])->filter()->join(' ') }}">
                    <td style="font-weight:600;">{{ $opp->title }}</td>
                    <td style="color:#888;font-size:12px;">{{ $opp->company?->name ?? '—' }}</td>
                    <td>
                        <span class="badge" style="background:{{ $meta['color'] }};color:{{ $meta['text'] }};">{{ $meta['label'] }}</span>
                    </td>
                    <td style="font-weight:700;color:var(--green);">{{ $opp->value ? number_format($opp->value, 2, ',', ' ').' zł' : '—' }}</td>
                    <td style="font-size:12px;color:#555;">{{ $opp->assignedUser?->name ?? '—' }}</td>
                    <td style="text-align:center;">
                        <div style="display:flex;gap:4px;justify-content:center;">
                            <button class="btn-icon btn-icon-edit" title="Edytuj"
                                onclick="openOpportunity({{ $opp->id }}, @js($opp->title), {{ $opp->company_id ?? 'null' }}, '{{ $opp->stage }}', {{ $opp->value ?? 'null' }}, '{{ $opp->expected_close_date?->format('Y-m-d') ?? '' }}', {{ $opp->assigned_to ?? 'null' }}, @js($opp->description ?? ''), @js($opp->notes ?? ''), @js($opp->company ? route('companies.show', $opp->company) : null), @js($opp->relatedUsers->pluck('id')->values()), @js($opp->tasks->map(fn($task) => ['archived' => $task->trashed(), 'title' => $task->title, 'assigned' => $task->assignedUser?->name, 'due_date' => $task->due_date?->format('d.m.Y'), 'status' => $statusMeta[$task->status]['label'] ?? $task->status])))"><i class="ti ti-pencil"></i></button>
                            @if($canManageCrm)
                                <form method="POST" action="{{ route('crm.opportunities.duplicate', $opp) }}" onsubmit="return confirm('Utworzyć kopię tej szansy?')" style="display:inline;">
                                    @csrf
                                    <button type="submit" class="btn-icon" title="Kopiuj szansę"><i class="ti ti-copy"></i></button>
                                </form>
                            @endif
                            @include('crm.delete-opportunity')
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

{{-- ═══ TAB: ZADANIA ═══ --}}
@if($currentTab === 'tasks')

{{-- Moje zadania --}}
<div class="task-table-wrap mine">
    <div class="task-hdr mine">
        <div style="display:flex;align-items:center;gap:10px;">
            <div style="width:8px;height:8px;border-radius:50%;background:var(--green);"></div>
            <span style="font-family:'Manrope',sans-serif;font-size:14px;font-weight:700;color:var(--green);">Moje zadania</span>
            <span style="font-size:12px;color:#888;">({{ $myTasks->count() }})</span>
        </div>
        <div class="search-box">
            <i class="ti ti-search"></i>
            <input type="text" placeholder="Szukaj..." oninput="filterTable('my-tasks-tbody', this.value, [0,1,2])">
        </div>
    </div>
    <table class="crm-table" style="background:#fff;">
        <thead>
            <tr>
                <th onclick="sortTable('my-tasks-tbody',0)">Zadanie <span class="sort-icon">⇅</span></th>
                <th onclick="sortTable('my-tasks-tbody',1)">Firma <span class="sort-icon">⇅</span></th>
                <th onclick="sortTable('my-tasks-tbody',2)">Przypisany <span class="sort-icon">⇅</span></th>
                <th onclick="sortTable('my-tasks-tbody',3)">Termin <span class="sort-icon">⇅</span></th>
                <th onclick="sortTable('my-tasks-tbody',4)">Priorytet <span class="sort-icon">⇅</span></th>
                <th onclick="sortTable('my-tasks-tbody',5)">Status <span class="sort-icon">⇅</span></th>
                <th style="text-align:center;">Akcje</th>
            </tr>
        </thead>
        <tbody id="my-tasks-tbody">
            @forelse($myTasks as $task)
            @php
                $overdue = $task->due_date && $task->due_date->isBefore(today()) && $task->status === 'todo';
            @endphp
            <tr data-search-extra="{{ $task->description }}">
                <td style="font-weight:600;">{{ $task->title }}</td>
                <td style="color:#888;font-size:12px;">{{ $task->company?->name ?? '—' }}</td>
                <td>
                    <div style="display:flex;align-items:center;gap:8px;">
                        <div style="width:26px;height:26px;border-radius:50%;background:var(--green);color:#fff;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:700;flex-shrink:0;">
                            <x-user-avatar :user="$task->assignedUser" />
                        </div>
                        @include('partials.task-confirmations', ['completionTask' => $task])
                    </div>
                </td>
                <td data-sort-value="{{ $task->due_date?->format('Y-m-d') }} {{ $task->scheduled_time }}" style="font-size:12px;color:{{ $overdue ? '#B91C1C' : '#888' }};font-weight:{{ $overdue ? '700' : '400' }};">
                    {{ $task->due_date?->format('d.m.Y') ?? '—' }} @if($task->scheduled_time) · {{ substr($task->scheduled_time,0,5) }} @endif
                    @if($overdue)<span style="font-size:10px;margin-left:4px;">⚠</span>@endif
                </td>
                <td><span class="badge {{ $priorityMeta[$task->priority]['class'] }}">{{ $priorityMeta[$task->priority]['label'] }}</span></td>
                <td data-sort-value="{{ ['todo' => 0, 'in_progress' => 1, 'done' => 2][$task->status] ?? 3 }}"><span class="badge {{ $overdue ? 'badge-red' : $statusMeta[$task->status]['class'] }}">{{ $statusMeta[$task->status]['label'] }}</span></td>
                <td style="text-align:center;">
                    <div style="display:flex;gap:4px;justify-content:center;">
                        @if($canManageOwnTasks)<button class="btn-icon btn-icon-edit" title="Edytuj" onclick="openEditTask({{ $task->id }}, @js($task->title), @js($task->description), {{ $task->assigned_to ?? 'null' }}, {{ $task->company_id ?? 'null' }}, @js($task->due_date?->format('Y-m-d')), '{{ $task->priority }}', '{{ $task->status }}', {{ $task->crm_opportunity_id ?? 'null' }}, {{ count(app(\App\Services\TaskCompletionService::class)->people($task)) }}, {{ count(array_intersect(app(\App\Services\TaskCompletionService::class)->people($task), array_keys($task->completion_confirmations ?? []))) }})">
                            <i class="ti ti-pencil"></i>
                        </button>
                        @if(app(\App\Services\TaskCompletionService::class)->complete($task))
                        <form method="POST" action="{{ route('crm.tasks.destroy', $task) }}" style="display:inline;" onsubmit="return confirm('Zarchiwizować zadanie?')">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn-icon btn-icon-archive" title="Archiwizuj zadanie" aria-label="Archiwizuj zadanie"><i class="ti ti-archive" aria-hidden="true"></i></button>
                        </form>
                        @endif
                        @include('partials.google-calendar-task', ['googleTask' => $task])
                        @include('partials.task-delete-button', ['deletionTask' => $task])
                        @endif
                    </div>
                </td>
            </tr>
            @empty
            <tr><td colspan="7" style="padding:24px;text-align:center;color:#aaa;">Brak zadań</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

@if($canViewTeamTasks)
{{-- Zadania zespołu --}}
<div class="task-table-wrap team">
    <div class="task-hdr team">
        <div style="display:flex;align-items:center;gap:10px;">
            <span style="font-family:'Manrope',sans-serif;font-size:14px;font-weight:700;color:#1A1A1A;">Zadania zespołu</span>
            <span style="font-size:12px;color:#888;">({{ $otherTasks->count() }})</span>
        </div>
        <div class="search-box">
            <i class="ti ti-search"></i>
            <input type="text" placeholder="Szukaj..." oninput="filterTable('team-tasks-tbody', this.value, [0,1,2])">
        </div>
    </div>
    <table class="crm-table" style="background:#fff;">
        <thead>
            <tr>
                <th onclick="sortTable('team-tasks-tbody',0)">Zadanie <span class="sort-icon">⇅</span></th>
                <th onclick="sortTable('team-tasks-tbody',1)">Firma <span class="sort-icon">⇅</span></th>
                <th onclick="sortTable('team-tasks-tbody',2)">Przypisany <span class="sort-icon">⇅</span></th>
                <th onclick="sortTable('team-tasks-tbody',3)">Termin <span class="sort-icon">⇅</span></th>
                <th onclick="sortTable('team-tasks-tbody',4)">Priorytet <span class="sort-icon">⇅</span></th>
                <th onclick="sortTable('team-tasks-tbody',5)">Status <span class="sort-icon">⇅</span></th>
                <th style="text-align:center;">Akcje</th>
            </tr>
        </thead>
        <tbody id="team-tasks-tbody">
            @forelse($otherTasks as $task)
            @php $overdue = $task->due_date && $task->due_date->isBefore(today()) && $task->status === 'todo'; @endphp
            <tr data-search-extra="{{ $task->description }}">
                <td style="font-weight:600;">{{ $task->title }}</td>
                <td style="color:#888;font-size:12px;">{{ $task->company?->name ?? '—' }}</td>
                <td>
                    <div style="display:flex;align-items:center;gap:8px;">
                        <div style="width:26px;height:26px;border-radius:50%;background:#94C4B0;color:#fff;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:700;flex-shrink:0;">
                            <x-user-avatar :user="$task->assignedUser" />
                        </div>
                        @include('partials.task-confirmations', ['completionTask' => $task])
                    </div>
                </td>
                <td data-sort-value="{{ $task->due_date?->format('Y-m-d') }} {{ $task->scheduled_time }}" style="font-size:12px;color:{{ $overdue ? '#B91C1C' : '#888' }};font-weight:{{ $overdue ? '700' : '400' }};">
                    {{ $task->due_date?->format('d.m.Y') ?? '—' }} @if($task->scheduled_time) · {{ substr($task->scheduled_time,0,5) }} @endif
                    @if($overdue)<span style="font-size:10px;margin-left:4px;">⚠</span>@endif
                </td>
                <td><span class="badge {{ $priorityMeta[$task->priority]['class'] }}">{{ $priorityMeta[$task->priority]['label'] }}</span></td>
                <td data-sort-value="{{ ['todo' => 0, 'in_progress' => 1, 'done' => 2][$task->status] ?? 3 }}"><span class="badge {{ $overdue ? 'badge-red' : $statusMeta[$task->status]['class'] }}">{{ $statusMeta[$task->status]['label'] }}</span></td>
                <td style="text-align:center;">
                    <div style="display:flex;gap:4px;justify-content:center;">
                        <button class="btn-icon btn-icon-edit" title="Edytuj" onclick="openEditTask({{ $task->id }}, @js($task->title), @js($task->description), {{ $task->assigned_to ?? 'null' }}, {{ $task->company_id ?? 'null' }}, @js($task->due_date?->format('Y-m-d')), '{{ $task->priority }}', '{{ $task->status }}', {{ $task->crm_opportunity_id ?? 'null' }}, {{ count(app(\App\Services\TaskCompletionService::class)->people($task)) }}, {{ count(array_intersect(app(\App\Services\TaskCompletionService::class)->people($task), array_keys($task->completion_confirmations ?? []))) }})">
                            <i class="ti ti-pencil"></i>
                        </button>
                        @if(app(\App\Services\TaskCompletionService::class)->complete($task))
                        <form method="POST" action="{{ route('crm.tasks.destroy', $task) }}" style="display:inline;" onsubmit="return confirm('Zarchiwizować zadanie?')">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn-icon btn-icon-archive" title="Archiwizuj zadanie" aria-label="Archiwizuj zadanie"><i class="ti ti-archive" aria-hidden="true"></i></button>
                        </form>
                        @endif
                        @include('partials.google-calendar-task', ['googleTask' => $task])
                        @include('partials.task-delete-button', ['deletionTask' => $task])
                    </div>
                </td>
            </tr>
            @empty
            <tr><td colspan="7" style="padding:24px;text-align:center;color:#aaa;">Brak zadań innych użytkowników</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endif
@endif

{{-- ═══ TAB: AUDYTY ═══ --}}
@if($currentTab === 'trash' && $canManageTeamTasks)
<p><a href="{{route('board.mine',['archive'=>1])}}">Archiwum na Mojej tablicy — filtry źródeł i użytkowników</a></p>
@php
    $archiveQuery = app(\App\Services\BoardAccessService::class)->visible(auth()->user())->onlyTrashed();
    if (!auth()->user()->can('board.team.view') && !app(\App\Services\AuditorAccessService::class)->hasFullAccess(auth()->user())) {
        $archiveQuery->where(fn($q) => $q->where('assigned_to',auth()->id())->orWhereHas('participants',fn($p)=>$p->whereKey(auth()->id())));
    }
    $archiveCards = $archiveQuery->with(['project','audit','stage','assignee','participants'])->orderByDesc('deleted_at')->orderByDesc('id')->paginate(90,['*'],'archive_page')->appends(['tab'=>'trash']);
@endphp
@include('boards.cards',['cards'=>$archiveCards,'archivedBoard'=>true,'boardManage'=>false,'personalBoard'=>true])
{{$archiveCards->links()}}
<h2>Archiwum zadań CRM</h2>
<div class="table-card" style="margin-bottom:16px;">
    <div class="table-card-header">
        <div class="table-card-title"><i class="ti ti-chart-bar" style="color:var(--green);margin-right:6px;"></i> Zarchiwizowane zadania według przypisanej osoby</div>
    </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap;padding:16px;">
        @forelse($trashTaskSummary as $person => $count)
            <div style="min-width:170px;background:#FAFAF6;border:1px solid #E5E1D8;border-radius:9px;padding:11px 13px;">
                <div style="font-size:12px;color:#666;">{{ $person }}</div>
                <div style="font-size:20px;font-weight:800;color:var(--green);margin-top:3px;">{{ $count }}</div>
            </div>
        @empty
            <div style="font-size:13px;color:#999;">Brak zarchiwizowanych zadań CRM.</div>
        @endforelse
    </div>
</div>

<div class="table-card">
    <div class="table-card-header">
        <div class="table-card-title"><i class="ti ti-trash" style="color:#B91C1C;margin-right:6px;"></i> Zarchiwizowane zadania ({{ $trashTasks->count() }})</div>
        <div class="search-box"><i class="ti ti-search"></i><input type="text" placeholder="Szukaj..." oninput="filterTable('trash-tasks-tbody', this.value, [0,1,2,3])"></div>
    </div>
    <div style="overflow-x:auto;">
        <table class="crm-table">
            <thead><tr><th>Zadanie</th><th>Firma</th><th>Przypisany</th><th>Termin</th><th>Zarchiwizowano</th><th>Zarchiwizował</th><th>Akcje</th></tr></thead>
            <tbody id="trash-tasks-tbody">
                @forelse($trashTasks as $task)
                    <tr>
                        <td><div style="font-weight:700;">{{ $task->title }}</div>@if($task->description)<div style="font-size:11px;color:#888;">{{ \Illuminate\Support\Str::limit($task->description, 90) }}</div>@endif</td>
                        <td style="font-size:12px;color:#666;">{{ $task->company?->name ?? '—' }}</td>
                        <td style="font-size:12px;">@include('partials.task-confirmations', ['completionTask' => $task])</td>
                        <td data-sort-value="{{ $task->due_date?->format('Y-m-d') }} {{ $task->scheduled_time }}" style="font-size:12px;color:#666;">{{ $task->due_date?->format('d.m.Y') ?? '—' }} @if($task->scheduled_time) · {{ substr($task->scheduled_time,0,5) }} @endif</td>
                        <td data-sort-value="{{ $task->deleted_at?->timestamp }}" style="font-size:12px;color:#666;">{{ $task->deleted_at?->format('d.m.Y H:i') ?? '—' }}</td>
                        <td style="font-size:12px;color:#666;">{{ $task->deletedBy?->name ?? '—' }}</td>
                        <td>
                            <form method="POST" action="{{ route('crm.tasks.restore', $task->id) }}">
                                @csrf @method('PATCH')
                                <button type="submit" class="btn-secondary" style="padding:5px 9px;"><i class="ti ti-restore"></i> Przywróć</button>
                            </form>
                            @include('partials.task-delete-button', ['deletionTask' => $task])
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" style="padding:28px;text-align:center;color:#999;">Brak zarchiwizowanych zadań CRM.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif

@if($auditsEnabled && $currentTab === 'audits')
<div class="table-card">
    <div class="table-card-header">
        <div class="table-card-title"><i class="ti ti-clipboard-check" style="color:var(--green);margin-right:6px;"></i> Audyty ({{ $audits->count() }})</div>
        <div class="search-box">
            <i class="ti ti-search"></i>
            <input type="text" placeholder="Szukaj audytów..." oninput="filterTable('audits-tbody', this.value, [0,1])">
        </div>
    </div>
    <div style="overflow-x:auto;">
        <table class="crm-table">
            <thead>
                <tr>
                    <th onclick="sortTable('audits-tbody',0)">Tytuł audytu <span class="sort-icon">⇅</span></th>
                    <th onclick="sortTable('audits-tbody',1)">Firma <span class="sort-icon">⇅</span></th>
                    <th onclick="sortTable('audits-tbody',2)">Status <span class="sort-icon">⇅</span></th>
                    <th onclick="sortTable('audits-tbody',3)">Data <span class="sort-icon">⇅</span></th>
                    <th style="text-align:center;">Akcje</th>
                </tr>
            </thead>
            <tbody id="audits-tbody">
                @forelse($audits as $audit)
                @php
                    $auditBadge = match($audit->status) {
                        'draft'       => 'badge-gray',
                        'in_progress' => 'badge-blue',
                        'done'        => 'badge-green',
                        'cancelled'   => 'badge-red',
                        default       => 'badge-gray',
                    };
                    $auditLabel = match($audit->status) {
                        'draft'       => 'Szkic',
                        'in_progress' => 'W trakcie',
                        'done'        => 'Zakończony',
                        'cancelled'   => 'Odwołany',
                        default       => $audit->status,
                    };
                @endphp
                <tr>
                    <td style="font-weight:600;">{{ $audit->title }}</td>
                    <td style="color:#888;font-size:12px;">
                        @if($audit->company)
                            <a href="{{ route('companies.show', $audit->company) }}" style="color:var(--green);text-decoration:none;font-weight:600;">{{ $audit->company->name }}</a>
                        @else
                            —
                        @endif
                    </td>
                    <td><span class="badge {{ $auditBadge }}">{{ $auditLabel }}</span></td>
                    <td style="color:#7a8a80;font-size:12px;">{{ $audit->created_at->format('d.m.Y') }}</td>
                    <td style="text-align:center;">
                        @if($audit->company)
                        <a href="{{ route('companies.show', $audit->company) }}" class="btn-icon btn-icon-view" title="Podgląd w karcie firmy">
                            <i class="ti ti-eye"></i>
                        </a>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" style="padding:40px;text-align:center;color:#aaa;">
                        <i class="ti ti-clipboard-off" style="font-size:40px;display:block;margin-bottom:8px;"></i>
                        Brak audytów w systemie.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif

{{-- ═══ TAB: ARCHIWUM ═══ --}}
@if($currentTab === 'archive')
<div class="archive-info">
    <i class="ti ti-info-circle"></i>
    Firmy w archiwum mają zachowane dane. Możesz je przywrócić lub trwale usunąć (tylko jeśli nie mają ofert ani audytów).
</div>
<div class="table-card">
    <div class="table-card-header">
        <div class="table-card-title"><i class="ti ti-archive" style="color:#92400E;margin-right:6px;"></i> Archiwum firm ({{ $archivedCompanies->count() }})</div>
        <div class="search-box">
            <i class="ti ti-search"></i>
            <input type="text" placeholder="Szukaj w archiwum..." oninput="filterTable('archive-tbody', this.value, [0,1,2])">
        </div>
    </div>
    <div style="overflow-x:auto;">
        <table class="crm-table">
            <thead>
                <tr>
                    <th onclick="sortTable('archive-tbody',0)">Firma <span class="sort-icon">⇅</span></th>
                    <th onclick="sortTable('archive-tbody',1)">NIP <span class="sort-icon">⇅</span></th>
                    <th onclick="sortTable('archive-tbody',2)">Miasto <span class="sort-icon">⇅</span></th>
                    <th onclick="sortTable('archive-tbody',3,true)">Oferty <span class="sort-icon">⇅</span></th>
                    @if($auditsEnabled)
                        <th onclick="sortTable('archive-tbody',4,true)">Audyty <span class="sort-icon">⇅</span></th>
                    @endif
                    <th style="text-align:center;">Akcje</th>
                </tr>
            </thead>
            <tbody id="archive-tbody">
                @forelse($archivedCompanies as $company)
                <tr style="opacity:.85;">
                    <td>
                        <span style="font-weight:600;color:#555;">{{ $company->name }}</span>
                    </td>
                    <td style="color:#aaa;font-size:12px;">{{ $company->nip ?? '—' }}</td>
                    <td style="color:#888;">{{ $company->city ?? '—' }}</td>
                    <td style="color:#888;">{{ $company->offers->count() }}</td>
                    @if($auditsEnabled)
                        <td style="color:#888;">{{ $company->audits->count() }}</td>
                    @endif
                    <td style="text-align:center;">
                        <div style="display:flex;gap:4px;justify-content:center;">
                            <a href="{{ route('companies.show', $company) }}" class="btn-icon btn-icon-view" title="Podgląd">
                                <i class="ti ti-eye"></i>
                            </a>
                            <button type="button" class="btn-icon" title="Edytuj" style="background:#EFF6FF;color:#1D4ED8;border:1px solid #BFDBFE;" onclick="openEditCompanyModal({{ $company->id }}, '{{ addslashes($company->name) }}', '{{ addslashes($company->nip ?? '') }}', '{{ addslashes($company->email ?? '') }}', '{{ addslashes($company->phone ?? '') }}', '{{ addslashes($company->address ?? '') }}', '{{ addslashes($company->city ?? '') }}', '{{ addslashes($company->source ?? '') }}', '{{ addslashes($company->notes ?? '') }}', '{{$company->company_type}}', @js($company->postcode))">
                                <i class="ti ti-pencil"></i>
                            </button>
                            <form method="POST" action="{{ route('crm.companies.restore', $company) }}" style="display:inline;">
                                @csrf @method('PATCH')
                                <button type="submit" class="btn-icon btn-icon-restore" title="Przywróć">
                                    <i class="ti ti-arrow-back-up"></i>
                                </button>
                            </form>
                            @if($company->offers->count() === 0 && $company->audits->count() === 0)
                            <form method="POST" action="{{ route('crm.companies.destroy', $company) }}" style="display:inline;">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn-icon btn-icon-delete" title="Usuń trwale"
                                    onclick="return confirm('Trwale usunąć firmę {{ addslashes($company->name) }}? Tej operacji nie można cofnąć.')">
                                    <i class="ti ti-trash"></i>
                                </button>
                            </form>
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" style="padding:40px;text-align:center;color:#aaa;">
                        <i class="ti ti-archive" style="font-size:40px;display:block;margin-bottom:8px;"></i>
                        Archiwum jest puste
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif

{{-- ═══ NIEKOMPLETNE POWIĄZANIA UŻYTKOWNIKÓW ═══ --}}
@if($orphanedAssignments->count() > 0)
<div class="table-card" style="margin-top:20px;border-left:4px solid #DC2626;">
    <div class="table-card-header" style="background:#FEE2E2;">
        <div class="table-card-title" style="color:#991B1B;"><i class="ti ti-alert-circle" style="margin-right:6px;"></i> Niekompletne powiązania użytkowników ({{ $orphanedAssignments->count() }})</div>
    </div>
    <div style="overflow-x:auto;">
        <table class="crm-table">
            <thead>
                <tr>
                    <th>Użytkownik</th>
                    <th>Email</th>
                    <th>Przydzielona firma</th>
                    <th>Status</th>
                    <th style="text-align:center;">Akcje</th>
                </tr>
            </thead>
            <tbody>
                @foreach($orphanedAssignments as $assignment)
                <tr style="background:#FFFBFB;">
                    <td style="font-weight:600;">{{ $assignment->user_name ?? '—' }}</td>
                    <td style="color:#888;font-size:12px;">{{ $assignment->user_email ?? '—' }}</td>
                    <td style="color:#DC2626;font-weight:600;">
                        {{ $assignment->company_name ?? '(USUNIĘTA)' }}
                        @if(is_null($assignment->company_name))
                            <span style="display:inline-block;background:#FEE2E2;color:#991B1B;padding:2px 8px;border-radius:4px;font-size:11px;font-weight:700;margin-left:6px;">NIEISTNIEJĄCA</span>
                        @elseif($assignment->archived_at)
                            <span style="display:inline-block;background:#FEF3C7;color:#92400E;padding:2px 8px;border-radius:4px;font-size:11px;font-weight:700;margin-left:6px;">ZARCHIWIZOWANA</span>
                        @endif
                    </td>
                    <td>
                        <span class="badge badge-red">Brak dostępu</span>
                    </td>
                    <td style="text-align:center;">
                        <form method="POST" action="{{ route('crm.detach-orphaned-user', $assignment->id) }}" style="display:inline;" onsubmit="return confirm('Czy na pewno odłączyć tego użytkownika? Powiązanie zostanie usunięte.');">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn-icon btn-icon-delete" title="Usuń powiązanie">
                                <i class="ti ti-trash"></i>
                            </button>
                        </form>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div style="padding:14px 18px;background:#FFFBFB;border-top:1px solid #FEE2E2;font-size:12px;color:#DC2626;">
        <i class="ti ti-info-circle" style="margin-right:4px;"></i>
        <strong>Uwaga:</strong> Te użytkowniki są przydzieleni do firm które zostały usunięte lub zarchiwizowane. Aby uniknąć problemów z usuwaniem użytkowników, należy je odłączyć.
    </div>
</div>
@endif

{{-- ═══ MODAL: NOWA SZANSA ═══ --}}
<div id="modal-opp" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9000;align-items:center;justify-content:center;">
    <div style="background:#fff;border-radius:14px;padding:28px;width:100%;max-width:500px;max-height:90vh;overflow:auto;box-shadow:0 20px 60px rgba(0,0,0,.25);">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;">
            <div style="font-family:'Manrope',sans-serif;font-size:16px;font-weight:700;"><i class="ti ti-target" style="color:var(--green);margin-right:8px;"></i>Nowa szansa</div>
            <button onclick="document.getElementById('modal-opp').style.display='none'" style="background:none;border:none;cursor:pointer;font-size:20px;color:#888;">×</button>
        </div>
        <form method="POST" action="{{ route('crm.opportunities.store') }}">
            @csrf
            <div style="margin-bottom:12px;">
                <label class="field-label" style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Tytuł *</label>
                <input type="text" name="title" required class="field-input" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;box-sizing:border-box;">
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
                <div>
                    <label for="new-opp-company" style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Firma</label>
                    @include('crm.company-search')
                    <select id="new-opp-company" name="company_id" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;">
                        <option value="">— bez klienta —</option>
                        @foreach($companies as $c)
                        <option value="{{ $c->id }}">{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Etap</label>
                    <select name="stage" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;">
                        @foreach($stageMeta as $key => $meta)
                        <option value="{{ $key }}">{{ $meta['label'] }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
                <div>
                    <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Wartość (zł)</label>
                    <input type="number" name="value" min="0" step="0.01" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;box-sizing:border-box;">
                </div>
                <div>
                    <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Przypisany</label>
                    <select name="assigned_to" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;">
                        <option value="">— brak —</option>
                        @foreach($users as $u) @continue($u->hasRole('superadmin'))
                        <option value="{{ $u->id }}">{{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div style="margin-bottom:16px;">
                <label id="new-opp-related-label" style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:6px;font-family:'Manrope',sans-serif;">Osoby związane z leadem</label>
                <div class="field crm-opportunity-related">@include('projects.partials.member-picker',['users'=>$users,'selectedMembers'=>old('related_users',[]),'pickerId'=>'new-opp-related-picker','pickerLabelId'=>'new-opp-related-label','pickerAsField'=>true,'pickerOverlay'=>true,'pickerInputName'=>'related_users[]'])</div>
                <div style="font-size:11px;color:#888;margin-top:4px;">Możesz wskazać również osoby bez pełnego dostępu operacyjnego.</div>
            </div>
            <div style="margin-bottom:16px;">
                <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Notatki</label>
                <textarea name="notes" rows="2" data-lead-notes-autogrow style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;resize:none;box-sizing:border-box;"></textarea>
            </div>
            @include('crm.lead-action')
            <div style="display:flex;gap:10px;justify-content:flex-end;">
                <button type="button" onclick="document.getElementById('modal-opp').style.display='none'" class="btn-secondary">Anuluj</button>
                <button type="submit" class="btn-primary"><i class="ti ti-plus"></i> Dodaj szansę</button>
            </div>
        </form>
    </div>
</div>

{{-- ═══ MODAL: WAŻNY KONTAKT ═══ --}}
@if($canManageContacts)
<div id="modal-important-contact" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9000;align-items:center;justify-content:center;padding:18px;">
 <div style="background:#fff;border-radius:14px;padding:26px;width:100%;max-width:760px;max-height:92vh;overflow:auto;box-shadow:0 20px 60px rgba(0,0,0,.25);">
  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:18px"><div id="important-contact-modal-title" style="font-family:'Manrope',sans-serif;font-size:16px;font-weight:700"><i class="ti ti-address-book" style="color:var(--green);margin-right:8px"></i>Nowy ważny kontakt</div><button type="button" onclick="closeImportantContactModal()" style="background:none;border:none;cursor:pointer;font-size:20px;color:#888">×</button></div>
  <form id="form-important-contact" method="POST" action="{{route('crm.important-contacts.store')}}">@csrf
   <input id="important-contact-method" type="hidden" name="_method" value="PUT" disabled>
   <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px">
    <div class="contact-modal-field"><label>Imię *</label><input id="important-contact-first-name" name="first_name" required maxlength="120"></div><div class="contact-modal-field"><label>Nazwisko *</label><input id="important-contact-last-name" name="last_name" required maxlength="120"></div>
    <div class="contact-modal-field"><label>Firma</label><input id="important-contact-company-name" name="company_name" maxlength="255"></div><div class="contact-modal-field"><label>Stanowisko</label><input id="important-contact-position" name="position" maxlength="255" placeholder="np. projektant, inżynier, prezes"></div>
    <div class="contact-modal-field"><label>Specjalizacja</label><input id="important-contact-specialization" name="specialization" maxlength="255"></div><div class="contact-modal-field"><label>Telefon</label><input id="important-contact-phone" name="phone" maxlength="50"></div>
    <div class="contact-modal-field"><label>E-mail</label><input id="important-contact-email" name="email" type="email" maxlength="255"></div><div class="contact-modal-field"><label>LinkedIn</label><input id="important-contact-linkedin-url" name="linkedin_url" type="url" maxlength="500" placeholder="https://..."></div>
   </div>
   <div class="contact-modal-field" style="margin-top:12px"><label>Czym się zajmuje</label><textarea id="important-contact-activity-description" name="activity_description" rows="3" maxlength="3000"></textarea></div>
   <div class="contact-modal-field" style="margin-top:12px"><label>W czym może pomóc *</label><textarea id="important-contact-help-description" name="help_description" rows="4" maxlength="3000" required placeholder="Opisz wiedzę, kontakty i obszary, w których warto zwrócić się do tej osoby."></textarea></div>
   <div class="contact-modal-field" style="margin-top:12px"><label>Notatki</label><textarea id="important-contact-notes" name="notes" rows="2" maxlength="3000"></textarea></div>
   <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:18px"><button type="button" onclick="closeImportantContactModal()" class="btn-secondary">Anuluj</button><button type="submit" class="btn-primary"><i class="ti ti-device-floppy"></i> Zapisz kontakt</button></div>
  </form>
 </div>
</div>
@endif

{{-- ═══ MODAL: NOWE ZADANIE ═══ --}}
@if($canManageOwnTasks)
<div id="modal-task" data-task-modal role="dialog" aria-modal="true" aria-label="Nowe zadanie" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9000;align-items:center;justify-content:center;">
    <div style="background:#fff;border-radius:14px;padding:28px;width:100%;max-width:500px;box-shadow:0 20px 60px rgba(0,0,0,.25);">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;">
            <div style="font-family:'Manrope',sans-serif;font-size:16px;font-weight:700;"><i class="ti ti-checklist" style="color:var(--green);margin-right:8px;"></i>Nowe zadanie</div>
            <button onclick="document.getElementById('modal-task').style.display='none'" style="background:none;border:none;cursor:pointer;font-size:20px;color:#888;">×</button>
        </div>
        <form method="POST" action="{{ route('crm.tasks.store') }}">
            @csrf
            <div style="margin-bottom:12px;">
                <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Tytuł *</label>
                <input type="text" name="title" required style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;box-sizing:border-box;">
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
                <div>
                    <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Przypisany</label>
                    <select name="assigned_to" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;">
                        <option value="">— brak —</option>
                        @foreach($users as $u) @continue($u->hasRole('superadmin'))
                        <option value="{{ $u->id }}" {{ $u->id === auth()->id() ? 'selected' : '' }}>{{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Firma</label>
                    <select name="company_id" id="task-company" onchange="filterTaskOpportunities('task-company', 'task-opportunity')" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;">
                        <option value="">— brak —</option>
                        @foreach($companies as $c)
                        <option value="{{ $c->id }}">{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div style="margin-bottom:12px;">
                <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Szansa CRM</label>
                <select name="crm_opportunity_id" id="task-opportunity" onchange="selectTaskOpportunityCompany('task-opportunity', 'task-company')" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;">
                    <option value="">— bez powiązania —</option>
                    @foreach($taskOpportunities as $opportunity)
                        <option value="{{ $opportunity->id }}" data-company-id="{{ $opportunity->company_id }}">{{ $opportunity->title }}{{ $opportunity->company ? ' — '.$opportunity->company->name : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;margin-bottom:12px;">
                <div>
                    <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Termin</label>
                    <input type="date" name="due_date" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;box-sizing:border-box;">
                </div>
                <div>
                    <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Priorytet</label>
                    <select name="priority" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;">
                        <option value="medium">Średni</option>
                        <option value="high">Wysoki</option>
                        <option value="low">Niski</option>
                    </select>
                </div>
                <div>
                    <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Status</label>
                    <select name="status" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;">
                        <option value="todo">Do zrobienia</option>
                        <option value="in_progress">W toku</option>
                        <option value="done">Zrobione</option>
                    </select>
                </div>
            </div>
            <label style="display:block;margin-bottom:12px;">Godzina (opcjonalnie)<input type="time" name="scheduled_time" style="display:block;width:100%;padding:8px;border:1px solid #D0CCC0;border-radius:7px;"></label>
            @include('partials.task-participant-picker')
            <div style="margin-bottom:16px;">
                <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Opis</label>
                <textarea name="description" rows="2" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;resize:none;box-sizing:border-box;"></textarea>
            </div>
            @include('partials.google-calendar-assignment')
            <div style="display:flex;gap:10px;justify-content:flex-end;">
                <button type="button" onclick="document.getElementById('modal-task').style.display='none'" class="btn-secondary">Anuluj</button>
                <button type="submit" class="btn-primary"><i class="ti ti-plus"></i> Dodaj zadanie</button>
            </div>
        </form>
    </div>
</div>

{{-- ═══ MODAL: EDYCJA ZADANIA ═══ --}}
<div id="modal-task-edit" data-task-modal role="dialog" aria-modal="true" aria-label="Edytuj zadanie" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9000;align-items:center;justify-content:center;">
    <div style="background:#fff;border-radius:14px;padding:28px;width:100%;max-width:500px;box-shadow:0 20px 60px rgba(0,0,0,.25);">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;">
            <div style="font-family:'Manrope',sans-serif;font-size:16px;font-weight:700;"><i class="ti ti-pencil" style="color:#1D4ED8;margin-right:8px;"></i>Edytuj zadanie</div>
            <button onclick="document.getElementById('modal-task-edit').style.display='none'" style="background:none;border:none;cursor:pointer;font-size:20px;color:#888;">×</button>
        </div>
        <form method="POST" id="form-task-edit" action="">
            @csrf @method('PUT')
            <div style="margin-bottom:12px;">
                <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Tytuł *</label>
                <input type="text" name="title" id="edit-task-title" required style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;box-sizing:border-box;">
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
                <div>
                    <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Przypisany</label>
                    <select name="assigned_to" id="edit-task-assigned" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;">
                        <option value="">— brak —</option>
                        @foreach($users as $u) @continue($u->hasRole('superadmin'))
                        <option value="{{ $u->id }}">{{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Firma</label>
                    <select name="company_id" id="edit-task-company" onchange="filterTaskOpportunities('edit-task-company', 'edit-task-opportunity')" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;">
                        <option value="">— brak —</option>
                        @foreach($companies as $c)
                        <option value="{{ $c->id }}">{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div style="margin-bottom:12px;">
                <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Szansa CRM</label>
                <select name="crm_opportunity_id" id="edit-task-opportunity" onchange="selectTaskOpportunityCompany('edit-task-opportunity', 'edit-task-company')" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;">
                    <option value="">— bez powiązania —</option>
                    @foreach($taskOpportunities as $opportunity)
                        <option value="{{ $opportunity->id }}" data-company-id="{{ $opportunity->company_id }}">{{ $opportunity->title }}{{ $opportunity->company ? ' — '.$opportunity->company->name : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;margin-bottom:12px;">
                <div>
                    <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Termin</label>
                    <input type="date" name="due_date" id="edit-task-due" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;box-sizing:border-box;">
                </div>
                <div>
                    <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Priorytet</label>
                    <select name="priority" id="edit-task-priority" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;">
                        <option value="medium">Średni</option>
                        <option value="high">Wysoki</option>
                        <option value="low">Niski</option>
                    </select>
                </div>
                <div>
                    <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Status</label>
                    <select name="status" id="edit-task-status" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;">
                        <option value="todo">Do zrobienia</option>
                        <option value="in_progress">W toku</option>
                        <option value="done">Zrobione</option>
                    </select>
                </div>
            </div>
            <p id="edit-task-completion-note" hidden style="margin:0 0 12px;font-size:11px;line-height:1.5;color:#7a8a80;"></p>
            @include('partials.google-calendar-assignment')
            <label style="display:block;margin-bottom:12px;">Godzina (opcjonalnie)<input type="time" name="scheduled_time" id="edit-task-time" style="display:block;width:100%;padding:8px;border:1px solid #D0CCC0;border-radius:7px;"></label>
            <details id="edit-task-description-section" style="margin-bottom:16px;">
                <summary style="cursor:pointer;font-size:11px;font-weight:700;color:#555;margin-bottom:6px;">Opis (opcjonalnie)</summary>
                <textarea name="description" id="edit-task-desc" aria-label="Opis zadania" rows="2" placeholder="Dodatkowe informacje do zadania" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;resize:vertical;box-sizing:border-box;"></textarea>
            </details>
            <div style="display:flex;gap:10px;justify-content:flex-end;">
                <button type="button" onclick="document.getElementById('modal-task-edit').style.display='none'" class="btn-secondary">Anuluj</button>
                <button type="submit" class="btn-primary"><i class="ti ti-check"></i> Zapisz zmiany</button>
            </div>
        </form>
    </div>
</div>

<div id="modal-attach-offer" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9001;align-items:center;justify-content:center;padding:16px;">
    <div style="background:#fff;border-radius:14px;padding:24px;width:100%;max-width:480px;box-shadow:0 20px 60px rgba(0,0,0,.25);">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;">
            <div style="font-family:'Manrope',sans-serif;font-size:16px;font-weight:700;color:var(--green);"><i class="ti ti-link" style="margin-right:8px;"></i>Przypnij ofertę</div>
            <button type="button" onclick="closeAttachOffer()" style="background:none;border:none;cursor:pointer;font-size:20px;color:#888;">×</button>
        </div>
        <div id="attach-offer-lead-title" style="font-size:12px;color:#666;margin-bottom:16px;"></div>
        <form id="form-attach-offer" method="POST">
            @csrf
            <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:5px;font-family:'Manrope',sans-serif;">Nieprzypisana oferta tej firmy</label>
            <select name="offer_id" id="attach-offer-select" required style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:9px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;">
                <option value="">— wybierz ofertę —</option>
                @foreach($unlinkedOffers as $unlinkedOffer)
                    <option value="{{ $unlinkedOffer->id }}" data-company-id="{{ $unlinkedOffer->company_id }}">
                        {{ $unlinkedOffer->fullNumber() }} — {{ $unlinkedOffer->offer_title ?: 'bez tytułu' }}
                    </option>
                @endforeach
            </select>
            <div id="attach-offer-empty" style="display:none;font-size:12px;color:#888;margin-top:8px;">Brak nieprzypisanych ofert dla tej firmy.</div>
            <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:18px;">
                <button type="button" onclick="closeAttachOffer()" class="btn-secondary">Anuluj</button>
                <button type="submit" class="btn-primary"><i class="ti ti-link"></i> Przypnij</button>
            </div>
        </form>
    </div>
</div>
@endif

<div id="modal-edit-opp" data-task-modal role="dialog" aria-modal="true" aria-labelledby="opportunity-modal-title" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9000;align-items:center;justify-content:center;">
    <div class="crm-opportunity-window" style="background:#fff;border-radius:14px;padding:28px;width:100%;max-width:1080px;box-shadow:0 20px 60px rgba(0,0,0,.25);overflow-y:auto;">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;">
            <div id="opportunity-modal-title" style="font-family:'Manrope',sans-serif;font-size:16px;font-weight:700;"><i class="ti ti-target" style="color:var(--green);margin-right:8px;"></i>Szczegóły szansy</div>
            <button onclick="closeEditOpp()" style="background:none;border:none;cursor:pointer;font-size:20px;color:#888;">×</button>
        </div>
        <div class="crm-opportunity-layout">
        <form id="form-edit-opp" method="POST">
            @csrf
            @method('PATCH')
            <input type="hidden" id="edit-opp-id" name="opp_id">

            <div style="margin-bottom:12px;">
                <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Tytuł *</label>
                <input type="text" id="edit-opp-title" name="title" required
                    style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;box-sizing:border-box;">
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
                <div>
                    <label for="edit-opp-company" style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Firma</label>
                    @include('crm.company-search')
                    <select id="edit-opp-company" name="company_id"
                        style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;">
                        <option value="">— bez klienta —</option>
                        @foreach($companies as $c)
                        <option value="{{ $c->id }}">{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Etap</label>
                    <select id="edit-opp-stage" name="stage"
                        style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;">
                        @foreach($stageMeta as $key => $meta)
                        <option value="{{ $key }}">{{ $meta['label'] }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
                <div>
                    <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Wartość (zł)</label>
                    <input type="number" id="edit-opp-value" name="value" min="0" step="0.01"
                        style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;box-sizing:border-box;">
                </div>
                <div>
                    <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Termin zamknięcia</label>
                    <input type="date" id="edit-opp-date" name="expected_close_date"
                        style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;box-sizing:border-box;">
                </div>
            </div>

            <div style="margin-bottom:12px;">
                <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Przypisany</label>
                <select id="edit-opp-assigned" name="assigned_to"
                    style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;">
                    <option value="">— brak —</option>
                    @foreach($users as $u) @continue($u->hasRole('superadmin'))
                    <option value="{{ $u->id }}">{{ $u->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="crm-opportunity-related">
                <span id="edit-opp-related-label">Osoby związane z leadem</span>
                <div id="opportunity-related-view" class="crm-related-people"></div>
                <div id="opportunity-related-edit" class="field" hidden>
                    <span id="opportunity-related-preserved"></span>
                    @include('projects.partials.member-picker',['users'=>$users,'selectedMembers'=>[],'pickerId'=>'edit-opp-related-picker','pickerOverlay'=>true,'pickerLabelId'=>'edit-opp-related-label','pickerAsField'=>true,'pickerInputName'=>'related_users[]','pickerCheckboxClass'=>'edit-related-user'])
                </div>
            </div>

            <div style="margin-bottom:12px;">
                <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Opis</label>
                <textarea id="edit-opp-description" name="description" rows="2"
                    style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;resize:none;box-sizing:border-box;"></textarea>
            </div>

            <div style="margin-bottom:20px;">
                <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Notatki</label>
                <textarea id="edit-opp-notes" name="notes" rows="2" data-lead-notes-autogrow
                    style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;resize:none;box-sizing:border-box;"></textarea>
            </div>


            <div id="opportunity-edit-actions" style="display:none;gap:8px;justify-content:flex-end;">
                <button type="button" onclick="closeEditOpp()" class="btn-secondary">Anuluj</button>
                <button type="submit" class="btn-primary"><i class="ti ti-device-floppy"></i> Zapisz</button>
            </div>
        </form>
        <aside class="crm-opportunity-timeline">
            @include('crm.opportunity-history',['historyPrefix'=>'opportunity','historyCanAddAction'=>$canManageCrm || auth()->user()->can('crm.leads.manage')])
            @include('crm.opportunity-action-editor')
        </aside>
        </div>

        <div class="crm-opportunity-footer">
            <div id="opportunity-delete-actions" style="display:none;align-items:center;gap:8px;">
            @if($canManageCrm || auth()->user()->can('crm.leads.manage'))
                <button id="opportunity-enable-edit" type="button" onclick="enableOpportunityEdit()" class="btn-primary"><i class="ti ti-pencil"></i> Edytuj szansę</button>
            @endif
            @can('delete', new \App\Models\CrmOpportunity)
            <form method="POST" id="form-delete-opp" style="margin:0;">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn-icon btn-icon-delete" title="Usuń szansę" aria-label="Usuń szansę" onclick="return confirm('Usunąć tę szansę z CRM? Powiązane oferty i zadania pozostaną zachowane.')"><i class="ti ti-trash" aria-hidden="true"></i></button>
            </form>
            @endcan
            </div>
            <div id="opportunity-view-actions" style="display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap;">
                <a id="opportunity-company-link" href="#" class="btn-secondary"><i class="ti ti-building"></i> Przejdź do karty klienta</a>
                @if($canManageOwnTasks)<button type="button" onclick="openOpportunityTask()" class="btn-secondary"><i class="ti ti-checklist"></i> Dodaj zadanie</button>@endif
            </div>
        </div>

    </div>
</div>

{{-- MODAL: Edycja firmy --}}
<div id="modal-edit-company" style="display:none;position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,.45);align-items:center;justify-content:center;">
    <div style="background:#fff;border-radius:14px;width:100%;max-width:520px;box-shadow:0 8px 40px rgba(0,0,0,.18);overflow:hidden;">
        <div style="background:var(--green);padding:18px 24px;display:flex;align-items:center;justify-content:space-between;">
            <span style="color:#fff;font-size:16px;font-weight:700;"><i class="ti ti-building"></i> Edytuj firmę</span>
            <button onclick="closeEditCompanyModal()" style="background:none;border:none;color:#fff;font-size:22px;cursor:pointer;line-height:1;">&times;</button>
        </div>
        <form id="form-edit-company" method="POST" style="padding:24px;display:flex;flex-direction:column;gap:14px;">
            @csrf
            @method('PUT')
            <input type="hidden" id="edit-company-id">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                <div style="grid-column:1/-1;">
                    <label style="font-size:12px;font-weight:700;color:#374151;text-transform:uppercase;letter-spacing:.5px;">Nazwa firmy *</label>
                    <input type="text" id="edit-name" name="name" required
                        style="width:100%;margin-top:4px;padding:9px 12px;border:1.5px solid #D1D5DB;border-radius:8px;font-size:14px;font-family:inherit;box-sizing:border-box;">
                </div>
                <div>
                    <label style="font-size:12px;font-weight:700;color:#374151;text-transform:uppercase;letter-spacing:.5px;">NIP</label>
                    <div style="display:flex;gap:6px;margin-top:4px;">
                        <input type="text" id="edit-nip" name="nip"
                            style="min-width:0;flex:1;padding:9px 12px;border:1.5px solid #D1D5DB;border-radius:8px;font-size:14px;font-family:inherit;box-sizing:border-box;">
                        <button type="button" onclick="fetchCompanyEditFromGus()"
                            style="padding:8px 10px;border:1px solid #94C4B0;border-radius:8px;background:#F0F7F3;color:var(--green);font-size:12px;font-weight:700;cursor:pointer;white-space:nowrap;font-family:inherit;">
                            <i class="ti ti-download"></i> Pobierz po NIP
                        </button>
                    </div>
                    <div id="edit-gus-status" style="font-size:11px;margin-top:5px;min-height:15px;"></div>
                </div>
                <div style="grid-column:1/-1;"><label style="font-size:12px;font-weight:700;color:#374151;text-transform:uppercase;letter-spacing:.5px;">Rodzaj firmy</label><select id="edit-company-type" name="company_type" style="width:100%;margin-top:4px;padding:9px 12px;border:1.5px solid #D1D5DB;border-radius:8px;font-size:14px"><option value="client">Klient</option><option value="supplier">Dostawca</option></select></div>
                <div>
                    <label style="font-size:12px;font-weight:700;color:#374151;text-transform:uppercase;letter-spacing:.5px;">E-mail</label>
                    <input type="email" id="edit-email" name="email"
                        style="width:100%;margin-top:4px;padding:9px 12px;border:1.5px solid #D1D5DB;border-radius:8px;font-size:14px;font-family:inherit;box-sizing:border-box;">
                </div>
                <div>
                    <label style="font-size:12px;font-weight:700;color:#374151;text-transform:uppercase;letter-spacing:.5px;">Telefon</label>
                    <input type="text" id="edit-phone" name="phone"
                        style="width:100%;margin-top:4px;padding:9px 12px;border:1.5px solid #D1D5DB;border-radius:8px;font-size:14px;font-family:inherit;box-sizing:border-box;">
                </div>
                <div>
                    <label style="font-size:12px;font-weight:700;color:#374151;text-transform:uppercase;letter-spacing:.5px;">Adres</label>
                    <input type="text" id="edit-address" name="address"
                        style="width:100%;margin-top:4px;padding:9px 12px;border:1.5px solid #D1D5DB;border-radius:8px;font-size:14px;font-family:inherit;box-sizing:border-box;">
                </div>
                <div>
                    <label style="font-size:12px;font-weight:700;color:#374151;text-transform:uppercase;letter-spacing:.5px;">Kod pocztowy</label>
                    <input type="text" id="edit-postcode" name="postcode"
                        style="width:100%;margin-top:4px;padding:9px 12px;border:1.5px solid #D1D5DB;border-radius:8px;font-size:14px;font-family:inherit;box-sizing:border-box;">
                </div>
                <div>
                    <label style="font-size:12px;font-weight:700;color:#374151;text-transform:uppercase;letter-spacing:.5px;">Miasto</label>
                    <input type="text" id="edit-city" name="city"
                        style="width:100%;margin-top:4px;padding:9px 12px;border:1.5px solid #D1D5DB;border-radius:8px;font-size:14px;font-family:inherit;box-sizing:border-box;">
                </div>
                <div>
                    <label style="font-size:12px;font-weight:700;color:#374151;text-transform:uppercase;letter-spacing:.5px;">Źródło</label>
                    <input type="text" id="edit-source" name="source" placeholder="np. polecenie, targi, LinkedIn..."
                        style="width:100%;margin-top:4px;padding:9px 12px;border:1.5px solid #D1D5DB;border-radius:8px;font-size:14px;font-family:inherit;box-sizing:border-box;">
                </div>
                <div style="grid-column:1/-1;">
                    <label style="font-size:12px;font-weight:700;color:#374151;text-transform:uppercase;letter-spacing:.5px;">Notatki</label>
                    <textarea id="edit-notes" name="notes" rows="3"
                        style="width:100%;margin-top:4px;padding:9px 12px;border:1.5px solid #D1D5DB;border-radius:8px;font-size:14px;font-family:inherit;box-sizing:border-box;resize:vertical;"></textarea>
                </div>
            </div>
            <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:4px;">
                <button type="button" onclick="closeEditCompanyModal()"
                    style="padding:9px 20px;border:1.5px solid #D1D5DB;border-radius:8px;background:#fff;font-size:14px;font-weight:600;cursor:pointer;font-family:inherit;">
                    Anuluj
                </button>
                <button type="submit"
                    style="padding:9px 22px;border:none;border-radius:8px;background:var(--green);color:#fff;font-size:14px;font-weight:700;cursor:pointer;font-family:inherit;">
                    <i class="ti ti-check"></i> Zapisz zmiany
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openEditCompanyModal(id, name, nip, email, phone, address, city, source, notes, companyType, postcode) {
    document.getElementById('edit-company-id').value = id;
    document.getElementById('edit-name').value = name;
    document.getElementById('edit-nip').value = nip;
    document.getElementById('edit-email').value = email;
    document.getElementById('edit-phone').value = phone;
    document.getElementById('edit-address').value = address;
    document.getElementById('edit-city').value = city;
    document.getElementById('edit-postcode').value = postcode || '';
    document.getElementById('edit-source').value = source;
    document.getElementById('edit-notes').value = notes;
    document.getElementById('edit-company-type').value = companyType || 'client';
    document.getElementById('edit-gus-status').textContent = '';
    document.getElementById('form-edit-company').action = '/companies/' + id;
    document.getElementById('modal-edit-company').style.display = 'flex';
}
function closeEditCompanyModal() {
    document.getElementById('modal-edit-company').style.display = 'none';
}
document.getElementById('modal-edit-company').addEventListener('click', function(e) {
    if (e.target === this) closeEditCompanyModal();
});

function fetchCompanyEditFromGus() {
    const nipInput = document.getElementById('edit-nip');
    const nip = nipInput.value.replace(/[^0-9]/g, '');
    const status = document.getElementById('edit-gus-status');

    if (nip.length !== 10) {
        status.style.color = '#B91C1C';
        status.textContent = 'NIP musi mieć 10 cyfr.';
        return;
    }

    status.style.color = '#6B7280';
    status.textContent = 'Pobieranie danych firmy…';

    fetch('{{ route("companies.fetchGus") }}', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
        body: JSON.stringify({ nip })
    })
    .then(async response => {
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || 'Nie udało się pobrać danych firmy.');
        return data;
    })
    .then(data => {
        const fields = {
            name: document.getElementById('edit-name'),
            address: document.getElementById('edit-address'),
            city: document.getElementById('edit-city'),
            postcode: document.getElementById('edit-postcode'),
        };
        const hasExistingData = Object.values(fields).some(field => field.value.trim() !== '');
        if (hasExistingData && !confirm('Pobrane dane zastąpią obecną nazwę, adres i miasto w formularzu. Kontynuować?')) {
            status.style.color = '#6B7280';
            status.textContent = 'Nie zmieniono danych w formularzu.';
            return;
        }

        nipInput.value = nip;
        Object.entries(fields).forEach(([key, field]) => {
            field.value = data[key] || '';
            field.style.borderColor = data[key] ? '#2E7D32' : '#D1D5DB';
        });
        status.style.color = '#166534';
        status.textContent = 'Źródło: ' + data.source_label + '. ' + (data.warning || 'Sprawdź dane przed zapisem.');
    })
    .catch(error => {
        status.style.color = '#B91C1C';
        status.textContent = error.message;
    });
}
</script>

@endsection

@include('partials.lead-notes-autogrow')
@push('scripts')
<script type="module" src="{{ asset('js/crm-company-picker.js') }}?v=2"></script>
<script src="{{ asset('js/crm-opportunity-history.js') }}?v={{filemtime(public_path('js/crm-opportunity-history.js'))}}"></script>
<script src="{{ asset('js/member-picker-overlay.js') }}?v={{filemtime(public_path('js/member-picker-overlay.js'))}}" defer></script>
<script src="{{ asset('js/crm-opportunity-action.js') }}?v={{filemtime(public_path('js/crm-opportunity-action.js'))}}" defer></script>
<script>
function toggleDashboard(companyId, btn) {
    fetch(`/crm/companies/${companyId}/dashboard`, {
        method: 'PATCH',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
        }
    })
    .then(r => r.json())
    .then(data => {
        const on = data.show_in_dashboard;
        btn.style.background = on ? 'var(--green)' : '#D1D5DB';
        btn.querySelector('.knob').style.left = on ? '19px' : '3px';
        const row = btn.closest('tr');
        if (row) row.dataset.dashboard = on ? 'yes' : 'no';
        filterDashboard();
    });
}

function filterDashboard() {
    const val = document.getElementById('filter-dashboard')?.value || 'all';
    const search = document.getElementById('search-companies')?.value.toLowerCase() || '';
    document.querySelectorAll('#companies-tbody tr').forEach(row => {
        const dashMatch = val === 'all' || row.dataset.dashboard === val;
        const text = row.textContent.toLowerCase();
        const searchMatch = window.appListMatches ? window.appListMatches(text, search) : (!search || text.includes(search));
        row.style.display = dashMatch && searchMatch ? '' : 'none';
    });
}

function filterTable(tbodyId, query, cols) {
    const q = query.toLowerCase();
    document.querySelectorAll(`#${tbodyId} tr`).forEach(row => {
        const text = cols.map(i => row.cells[i]?.textContent || '').join(' ').toLowerCase();
        row.style.display = !q || text.includes(q) ? '' : 'none';
    });
}

const sortState = {};
function sortTable(tbodyId, colIdx, numeric = false) {
    const tbody = document.getElementById(tbodyId);
    if (!tbody) return;
    const key = tbodyId + colIdx;
    sortState[key] = sortState[key] === 'asc' ? 'desc' : 'asc';
    const dir = sortState[key];
    const rows = Array.from(tbody.querySelectorAll('tr'));
    rows.sort((a, b) => {
        let av = a.cells[colIdx]?.textContent.trim() || '';
        let bv = b.cells[colIdx]?.textContent.trim() || '';
        if (numeric) { av = parseFloat(av) || 0; bv = parseFloat(bv) || 0; }
        if (av < bv) return dir === 'asc' ? -1 : 1;
        if (av > bv) return dir === 'asc' ? 1 : -1;
        return 0;
    });
    rows.forEach(r => tbody.appendChild(r));
}

document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        ['modal-opp', 'modal-task', 'modal-task-edit', 'modal-important-contact'].forEach(id => {
            const modal = document.getElementById(id);
            if (modal) modal.style.display = 'none';
        });
    }
});

function openImportantContactModal(contact = null) {
    const modal = document.getElementById('modal-important-contact');
    if (!modal) return;
    const form = document.getElementById('form-important-contact');
    const method = document.getElementById('important-contact-method');
    const fields = ['first_name', 'last_name', 'company_name', 'position', 'specialization', 'phone', 'email', 'linkedin_url', 'activity_description', 'help_description', 'notes'];
    form.reset();
    form.action = contact ? `{{url('/crm/important-contacts')}}/${contact.id}` : @js(route('crm.important-contacts.store'));
    method.disabled = !contact;
    document.getElementById('important-contact-modal-title').innerHTML = `<i class="ti ti-address-book" style="color:var(--green);margin-right:8px"></i>${contact ? 'Edytuj ważny kontakt' : 'Nowy ważny kontakt'}`;
    fields.forEach(field => {
        const input = document.getElementById(`important-contact-${field.replaceAll('_', '-')}`);
        if (input) input.value = contact?.[field] ?? '';
    });
    modal.style.display = 'flex';
}

function closeImportantContactModal() {
    const modal = document.getElementById('modal-important-contact');
    if (modal) modal.style.display = 'none';
}

document.getElementById('important-contact-search')?.addEventListener('input', event => {
    const normalize = value => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const query = normalize(event.target.value);
    let visible = 0;
    document.querySelectorAll('.important-contact-card').forEach(card => {
        const matches = normalize(card.dataset.importantContactSearch || '').includes(query);
        card.hidden = !matches;
        if (matches) visible++;
    });
    const empty = document.getElementById('important-contact-search-empty');
    if (empty) empty.hidden = visible > 0 || !query;
});

@if($errors->importantContact->any())
document.addEventListener('DOMContentLoaded', () => openImportantContactModal());
@endif

function openOpportunityTask() {
    const opportunityId = document.getElementById('edit-opp-id').value;
    const companyId = document.getElementById('edit-opp-company').value;
    closeEditOpp();
    const modal = document.getElementById('modal-task');
    modal.querySelector('form').reset();
    document.getElementById('task-company').value = companyId;
    filterTaskOpportunities('task-company', 'task-opportunity');
    document.getElementById('task-opportunity').value = opportunityId;
    modal.style.display = 'flex';
}

function openEditTask(id, title, description, assignedTo, companyId, dueDate, priority, status, opportunityId, peopleCount = 1, confirmedCount = 0) {
    const baseUrl = '{{ url('/crm/tasks') }}/';
    document.getElementById('form-task-edit').action = baseUrl + id;
    document.getElementById('edit-task-title').value = title || '';
    document.getElementById('edit-task-desc').value = description || '';
    document.getElementById('edit-task-description-section').open = Boolean(description?.trim());
    const completionNote = document.getElementById('edit-task-completion-note');
    completionNote.hidden = peopleCount < 2;
    completionNote.textContent = peopleCount > 1 ? `Potwierdzono wykonanie: ${confirmedCount} z ${peopleCount} osób. „Zrobione” potwierdza Twój udział.` : '';
    document.getElementById('edit-task-due').value = dueDate || '';
    document.getElementById('edit-task-time').value = (@js($tasks->concat($myTasks)->pluck('scheduled_time', 'id'))[id] || '').slice(0, 5);
    const sel = (id, val) => { const el = document.getElementById(id); if (el) el.value = val ?? ''; };
    sel('edit-task-assigned', assignedTo);
    sel('edit-task-company', companyId);
    filterTaskOpportunities('edit-task-company', 'edit-task-opportunity');
    sel('edit-task-opportunity', opportunityId);
    sel('edit-task-priority', priority);
    sel('edit-task-status', status);
    document.getElementById('modal-task-edit').style.display = 'flex';
}

function openAttachOffer(opportunityId, companyId, title) {
    const modal = document.getElementById('modal-attach-offer');
    const select = document.getElementById('attach-offer-select');
    const form = document.getElementById('form-attach-offer');
    const empty = document.getElementById('attach-offer-empty');
    const baseUrl = '{{ url('/crm/opportunities') }}/';
    let available = 0;

    form.action = baseUrl + opportunityId + '/attach-offer';
    document.getElementById('attach-offer-lead-title').textContent = 'Lead: ' + title;
    select.value = '';

    Array.from(select.options).forEach((option) => {
        if (!option.value) return;
        const belongsToCompany = option.dataset.companyId === String(companyId);
        option.hidden = !belongsToCompany;
        option.disabled = !belongsToCompany;
        if (belongsToCompany) available += 1;
    });

    empty.style.display = available ? 'none' : 'block';
    modal.style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

function closeAttachOffer() {
    document.getElementById('modal-attach-offer').style.display = 'none';
    document.body.style.overflow = '';
}

function openOpportunity(id, title, companyId, stage, value, closeDate, assignedTo, description, notes, companyUrl, relatedUsers = [], linkedTasks = []) {
    populateOpportunityModal(id, title, companyId, stage, value, closeDate, assignedTo, description, notes, relatedUsers);
    renderOpportunityTasks(linkedTasks);
    setOpportunityModalMode(false, companyUrl);
    document.getElementById('modal-edit-opp').style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

function filterTaskOpportunities(companySelectId, opportunitySelectId) {
    const companyId = document.getElementById(companySelectId)?.value || '';
    const opportunitySelect = document.getElementById(opportunitySelectId);
    if (!opportunitySelect) return;
    Array.from(opportunitySelect.options).forEach(option => {
        if (!option.value) return;
        const visible = !companyId || option.dataset.companyId === companyId;
        option.hidden = !visible;
        option.disabled = !visible;
    });
    const selected = opportunitySelect.selectedOptions[0];
    if (selected?.disabled) opportunitySelect.value = '';
}

function selectTaskOpportunityCompany(opportunitySelectId, companySelectId) {
    const option = document.getElementById(opportunitySelectId)?.selectedOptions[0];
    if (!option?.value) return;
    const companySelect = document.getElementById(companySelectId);
    if (companySelect) companySelect.value = option.dataset.companyId || '';
}

function renderOpportunityTasks(tasks = []) {
    CrmOpportunityHistory.tasks('opportunity', tasks);
}

function openEditOpp(id, title, companyId, stage, value, closeDate, assignedTo, description, notes, relatedUsers = []) {
    populateOpportunityModal(id, title, companyId, stage, value, closeDate, assignedTo, description, notes, relatedUsers);
    setOpportunityModalMode(true, null);
    document.getElementById('modal-edit-opp').style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

const opportunityActivityHistory = @js($opportunities->mapWithKeys(fn ($opportunity) => [$opportunity->id => $opportunity->activities->map(fn ($activity) => ['id'=>$activity->id,'sort_date'=>$activity->occurred_on?->toDateString(),'description' => $activity->description, 'date' => $activity->occurred_on?->format('d.m.Y'), 'person' => $activity->performedBy?->name ?? 'Usunięty użytkownik', 'recorder' => $activity->user?->name ?? 'System'])->values()]));

const opportunityRelatedPeople = @js($opportunities->mapWithKeys(fn($opportunity)=>[$opportunity->id=>$opportunity->relatedUsers->map(fn($person)=>['id'=>$person->id,'name'=>$person->name])->values()]));

function renderOpportunityActivityHistory(id) {
    CrmOpportunityHistory.activities('opportunity', opportunityActivityHistory[id] || []);
}

function populateOpportunityModal(id, title, companyId, stage, value, closeDate, assignedTo, description, notes, relatedUsers = []) {
    renderOpportunityActivityHistory(id);
    document.querySelectorAll('#form-edit-opp .lead-action').forEach(section => { section.open = false; section.querySelectorAll('input, textarea, select').forEach(field => field.value = ''); });
    document.getElementById('edit-opp-id').value = id;
    document.getElementById('edit-opp-title').value = title;
    const companySelect = document.getElementById('edit-opp-company');
    companySelect.dispatchEvent(new Event('crm-company-reset'));
    companySelect.value = companyId || '';
    document.getElementById('edit-opp-stage').value = stage;
    document.getElementById('edit-opp-value').value = value || '';
    document.getElementById('edit-opp-date').value = closeDate || '';
    document.getElementById('edit-opp-assigned').value = assignedTo || '';
    document.getElementById('edit-opp-description').value = description || '';
    document.getElementById('edit-opp-notes').value = notes || '';
    document.querySelectorAll('.edit-related-user').forEach(input => {
        input.checked = relatedUsers.map(Number).includes(Number(input.value));
    });
    const availablePeople = [...document.querySelectorAll('.edit-related-user')].map(input => Number(input.value));
    const preservedPeople = document.getElementById('opportunity-related-preserved');
    preservedPeople.replaceChildren();
    relatedUsers.map(Number).filter(id => !availablePeople.includes(id)).forEach(id => {
        const hidden = document.createElement('input');
        hidden.type = 'hidden'; hidden.name = 'related_users[]'; hidden.value = String(id);
        preservedPeople.append(hidden);
    });

    const relatedView = document.getElementById('opportunity-related-view');
    const selectedPeople = opportunityRelatedPeople[id] || [];
    relatedView.textContent = selectedPeople.length ? selectedPeople.map(person => person.name).join(', ') : 'Brak powiązanych osób';
    const picker = document.getElementById('edit-opp-related-picker');
    picker.open = false;
    picker.querySelector('[data-member-search]').value = '';
    picker.dispatchEvent(new Event('input',{bubbles:true}));
    document.dispatchEvent(new CustomEvent('crm:opportunity-opened'));
    document.getElementById('form-edit-opp').action = '/crm/opportunities/' + id;
    const deleteForm = document.getElementById('form-delete-opp');
    if (deleteForm) deleteForm.action = '/crm/opportunities/' + id;
}

function setOpportunityModalMode(editing, companyUrl = null) {
    const form = document.getElementById('form-edit-opp');
    document.getElementById('opportunity-related-view').hidden = editing;
    document.getElementById('opportunity-related-edit').hidden = !editing;
    form.querySelectorAll('[data-company-picker-search]').forEach(section => section.hidden = !editing);
    form.querySelectorAll('.lead-action').forEach(section => section.hidden = !editing);
    form.querySelectorAll('input:not([type="hidden"]), select, textarea').forEach(field => {
        field.disabled = !editing;
    });

    document.getElementById('opportunity-modal-title').innerHTML = editing
        ? '<i class="ti ti-pencil" style="color:var(--green);margin-right:8px;"></i>Edytuj szansę'
        : '<i class="ti ti-target" style="color:var(--green);margin-right:8px;"></i>Szczegóły szansy';
    document.getElementById('opportunity-edit-actions').style.display = editing ? 'flex' : 'none';
    const leadActions = document.getElementById('opportunity-delete-actions');
    leadActions.style.display = leadActions.children.length ? 'flex' : 'none';
    const editButton = document.getElementById('opportunity-enable-edit');
    if (editButton) editButton.hidden = editing;
    document.getElementById('opportunity-view-actions').style.display = editing ? 'none' : 'flex';

    const companyLink = document.getElementById('opportunity-company-link');
    companyLink.style.display = !editing && companyUrl ? 'inline-flex' : 'none';
    companyLink.href = companyUrl || '#';
}

document.addEventListener('crm:action-created', event => {
    const {id,activity} = event.detail;
    opportunityActivityHistory[id] = [...(opportunityActivityHistory[id] || []),activity];
    if (String(document.getElementById('edit-opp-id').value) === String(id)) renderOpportunityActivityHistory(id);
});

function enableOpportunityEdit() {
    setOpportunityModalMode(true, null);
}

function closeEditOpp() {
    document.getElementById('modal-edit-opp').style.display = 'none';
    document.body.style.overflow = '';
}

document.getElementById('modal-edit-opp').addEventListener('click', function(e) {
    if (e.target === this) closeEditOpp();
});
</script>
@endpush
