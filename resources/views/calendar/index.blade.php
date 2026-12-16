@extends('layouts.app')

@section('title', 'Kalendarz')
@section('page-title', 'Kalendarz')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/board.css') }}">
<link rel="stylesheet" href="{{ asset('css/calendar-controls.css') }}">
<style>
    #calendar-editor { margin:auto; }
    .calendar-day[data-calendar-date] { cursor:pointer; }
    button.calendar-day-number { border:0;background:transparent;cursor:pointer;font:inherit; }
    .calendar-day[data-calendar-date]:hover { box-shadow:inset 0 0 0 1px var(--green); }
    .calendar-event.meeting { border-left-color:var(--green);background:#eef6f2; }
    .calendar-header { display:flex;align-items:flex-start;justify-content:space-between;gap:18px;flex-wrap:wrap;margin-bottom:20px; }
    .calendar-header h1 { margin:0;color:var(--green);font:700 24px 'Lato',sans-serif;display:flex;align-items:center;gap:10px; }
    .calendar-header p { margin:6px 0 0;color:#728078;font-size:13px; }
    .calendar-actions { display:flex;align-items:center;gap:8px;flex-wrap:wrap; }
    .calendar-filter { min-height:38px;padding:8px 34px 8px 11px;border:1px solid #D8D3C8;border-radius:8px;background:#fff;color:#30463a;font:600 12px 'Manrope',sans-serif; }
    .calendar-stats { display:grid;grid-template-columns:repeat(4,minmax(130px,1fr));gap:12px;margin-bottom:16px; }
    .calendar-stat { background:#fff;border:1px solid #E4E0D7;border-radius:10px;padding:12px 14px; }
    .calendar-stat span { display:block;color:#7a867f;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.04em; }
    .calendar-stat strong { display:block;margin-top:4px;color:#1e2d25;font-size:20px; }
    .calendar-shell { background:#fff;border:1px solid #DED9CF;border-radius:13px;overflow:hidden;box-shadow:0 2px 8px rgba(31,54,42,.05); }
    .calendar-titlebar { display:flex;align-items:center;justify-content:space-between;gap:12px;padding:15px 18px;background:#FAFAF7;border-bottom:1px solid #E8E4DB; }
    .calendar-titlebar h2 { margin:0;color:#263a2f;font:700 18px 'Lato',sans-serif;text-transform:capitalize; }
    .calendar-grid-wrap { overflow-x:auto; }
    .calendar-grid { min-width:1040px;display:grid;grid-template-columns:58px repeat(7,minmax(140px,1fr)); }
    .calendar-weekday { padding:9px 10px;background:#F4F5F1;color:#68756e;border-right:1px solid #E8E4DB;border-bottom:1px solid #DED9CF;text-align:center;font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.08em; }
    .calendar-week-number { display:flex;align-items:flex-start;justify-content:center;padding-top:13px;background:#F4F5F1;color:#69776f;border-right:1px solid #DED9CF;border-bottom:1px solid #ECE8E0;font-size:10px;font-weight:800;text-align:center;line-height:1.25; }
    .calendar-day { min-height:145px;padding:8px;border-right:1px solid #ECE8E0;border-bottom:1px solid #ECE8E0;background:#fff; }
    .calendar-day.sunday { border-right:0; }
    .calendar-day.outside { background:#FAFAF8; }
    .calendar-day.today { background:#F1F8F4;box-shadow:inset 0 0 0 2px var(--green); }
    .calendar-day-head { display:flex;align-items:center;justify-content:space-between;margin-bottom:7px; }
    .calendar-day-number { width:27px;height:27px;display:inline-flex;align-items:center;justify-content:center;border-radius:50%;font-size:12px;font-weight:800;color:#405047; }
    .outside .calendar-day-number { color:#ABB2AE; }
    .today .calendar-day-number { background:var(--green);color:#fff; }
    .calendar-day-count { color:#98A19C;font-size:10px;font-weight:700; }
    .calendar-events { display:flex;flex-direction:column;gap:5px;max-height:112px;overflow-y:auto;scrollbar-width:thin; }
    .calendar-event { display:block;padding:6px 7px;border-radius:6px;border-left:3px solid #64748B;background:#F5F7F6;color:#25342c;text-decoration:none;line-height:1.25; }
    .calendar-event:hover { filter:brightness(.97); }
    .calendar-event.overdue { border-left-color:#B91C1C!important;background:#FEF2F2!important;color:#B91C1C; }
    .calendar-event.priority-high { border-left-color:#DC2626;background:#FEF2F2; }
    .calendar-event.priority-medium { border-left-color:#D97706;background:#FFF8E8; }
    .calendar-event.priority-low { border-left-color:#2563EB;background:#EFF6FF; }
    .calendar-event.done { opacity:.62;border-left-color:#16A34A;background:#F0FDF4; }
    .calendar-event.business-trip { border-left-color:#7C3AED;background:#F5F3FF; }
    .calendar-event.leave { border-left-color:#0891B2;background:#ECFEFF; }
    .calendar-event.sick-leave { border-left-color:#DB2777;background:#FDF2F8; }
    .calendar-event-title { display:block;font-size:11px;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis; }
    .calendar-event-meta { display:block;margin-top:2px;color:#68756e;font-size:9px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis; }
    .calendar-empty { padding:38px;text-align:center;color:#89958e;font-size:13px; }
    .calendar-legend { display:flex;align-items:center;gap:14px;flex-wrap:wrap;padding:11px 18px;border-top:1px solid #E8E4DB;background:#FAFAF7;color:#68756e;font-size:10px; }
    .calendar-legend span { display:inline-flex;align-items:center;gap:5px; }
    .calendar-dot { width:8px;height:8px;border-radius:50%;display:inline-block; }
    @media(max-width:800px) { .calendar-stats{grid-template-columns:repeat(2,1fr)}.calendar-header h1{font-size:21px}.calendar-actions{width:100%}.calendar-filter{flex:1;min-width:150px} }
.calendar-people{position:relative}.calendar-people summary{list-style:none;cursor:pointer}.calendar-people summary::-webkit-details-marker{display:none}.calendar-people-options{position:absolute;right:0;top:100%;z-index:5;min-width:min(240px,75vw);padding:10px;background:#fff;border:1px solid #e5e1d8;border-radius:8px;box-shadow:0 8px 22px #0002}.calendar-people-list{max-height:260px;overflow:auto;margin-bottom:8px}.calendar-people-list label{display:block;padding:4px}
.calendar-projects .calendar-people-options{left:0;right:auto;width:min(360px,calc(100vw - 64px));min-width:0;box-sizing:border-box;margin-top:4px}
.calendar-projects .calendar-people-options label{display:flex;align-items:flex-start;gap:8px;padding:6px 0;font-size:13px;line-height:1.4;overflow-wrap:anywhere}
.calendar-projects .calendar-people-options input{flex:0 0 auto;width:auto;margin:3px 0 0}
.calendar-projects .calendar-people-list{margin-top:8px;padding-right:6px}
</style>
@endpush

@section('content')
@php
    $previousMonth = $month->subMonth()->format('Y-m');
    $nextMonth = $month->addMonth()->format('Y-m');
    $calendarFilterQuery = $calendarEventFilters + ['project_scope' => $projectScope, 'project_ids' => $selectedProjectIds];
    $queryBase = $calendarFilterQuery + ['scope' => $scope] + ($selectedUserIds ? ['user_ids' => $selectedUserIds] : []) + ($showUnassigned ? ['unassigned' => 1] : []);
    $statusLabels = ['todo' => 'To Do', 'in_progress' => 'W trakcie', 'done' => 'Wykonane'];
@endphp

<div class="calendar-header">
    <div>
        <h1><i class="ti ti-calendar-month"></i> Kalendarz zadań</h1>
        <p>Kliknij dzień, aby dodać {{ $canCreateCrmTasks ? 'zadanie CRM lub spotkanie' : 'spotkanie' }}. Wpis pojawi się także na Mojej tablicy.</p>
    </div>
    <div class="calendar-actions">
        <a class="calendar-btn" href="{{route('calendar.google.index')}}"><i class="ti ti-brand-google"></i> Google Calendar</a>
        @if($canViewAttendance)<a class="calendar-btn" href="{{route('hr.attendance.show')}}"><i class="ti ti-calendar-check"></i> Moja lista obecności</a>@endif
        @if($canCreateCrmTasks)<button type="button" class="calendar-btn" data-calendar-new="task" data-date="{{ today()->format('Y-m-d') }}"><i class="ti ti-plus"></i> Dodaj zadanie</button>@endif
        <button type="button" class="calendar-btn" data-calendar-new="meeting" data-date="{{ today()->format('Y-m-d') }}"><i class="ti ti-calendar-plus"></i> Dodaj spotkanie</button>
        <a class="calendar-btn {{ $scope === 'mine' ? 'active' : '' }}" href="{{ route('calendar.index', ['month' => $month->format('Y-m'), 'scope' => 'mine'] + $calendarFilterQuery) }}"><i class="ti ti-user"></i> Moje zadania</a>
        @if($canViewTeam)
            <a class="calendar-btn {{ $scope === 'team' && !$selectedUserIds && !$showUnassigned ? 'active' : '' }}" href="{{ route('calendar.index', ['month' => $month->format('Y-m'), 'scope' => 'team'] + $calendarFilterQuery) }}"><i class="ti ti-users"></i> Cały zespół</a>
            <form method="GET" action="{{ route('calendar.index') }}">
                <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
                <input type="hidden" name="scope" value="team">
                @include('calendar.filter-values')
                <details class="calendar-people">
                    <summary class="calendar-btn {{ $selectedUserIds || $showUnassigned ? 'active' : '' }}"><i class="ti ti-users" aria-hidden="true"></i> Wybrane osoby @if($selectedUserIds || $showUnassigned) ({{ count($selectedUserIds) + (int) $showUnassigned }}) @endif</summary>
                    <div class="calendar-people-options">
                        <a class="calendar-btn" href="{{ route('calendar.index', ['month' => $month->format('Y-m'), 'scope' => 'team'] + $calendarFilterQuery) }}">Pokaż wszystkie osoby</a><div class="calendar-people-list">
                            <label><input type="checkbox" name="unassigned" value="1" @checked($showUnassigned)> Nieprzydzielone</label>
                            @foreach($users as $calendarUser)
                                <label><input type="checkbox" name="user_ids[]" value="{{ $calendarUser->id }}" @checked(in_array($calendarUser->id, $selectedUserIds, true))> {{ $calendarUser->name }}</label>
                            @endforeach
                        </div>
                        <button class="calendar-btn" type="submit">Pokaż</button>
                    </div>
                </details>
            </form>
        @endif
    </div>
</div>

@include('calendar.filters')
@if($showTasks || $showMeetings || $showProjects || $showAudits)
<div class="calendar-stats">
    <div class="calendar-stat"><span>Zadania w miesiącu</span><strong>{{ $stats['month'] }}</strong></div>
    <div class="calendar-stat"><span>Do wykonania</span><strong>{{ $stats['open'] }}</strong></div>
    <div class="calendar-stat"><span>Po terminie</span><strong style="color:{{ $stats['overdue'] ? '#B91C1C' : '#1e2d25' }}">{{ $stats['overdue'] }}</strong></div>
    <div class="calendar-stat"><span>Wykonane</span><strong style="color:#15803D">{{ $stats['done'] }}</strong></div>
</div>

@endif
<section class="calendar-shell">
    <div class="calendar-titlebar">
        <a class="calendar-btn" href="{{ route('calendar.index', ['month' => $previousMonth] + $queryBase) }}" aria-label="Poprzedni miesiąc"><i class="ti ti-chevron-left"></i></a>
        <div style="display:flex;align-items:center;gap:9px;">
            <h2>{{ $month->locale('pl')->translatedFormat('F Y') }}</h2>
            <a class="calendar-btn" href="{{ route('calendar.index', ['month' => now()->format('Y-m')] + $queryBase) }}">Dzisiaj</a>
        </div>
        <a class="calendar-btn" href="{{ route('calendar.index', ['month' => $nextMonth] + $queryBase) }}" aria-label="Następny miesiąc"><i class="ti ti-chevron-right"></i></a>
    </div>

    <div class="calendar-grid-wrap">
        <div class="calendar-grid">
            <div class="calendar-weekday">Tydz.</div>
            @foreach(['Poniedziałek','Wtorek','Środa','Czwartek','Piątek','Sobota','Niedziela'] as $weekday)
                <div class="calendar-weekday">{{ $weekday }}</div>
            @endforeach

            @foreach($days as $day)
                @php
                    $dayTasks = $tasksByDate->get($day->format('Y-m-d'), collect());
                    $dayHrEvents = $hrEventsByDate->get($day->format('Y-m-d'), collect());
                    $dayPersonal = $personalByDate->get($day->format('Y-m-d'), collect());
                @endphp
                @if($day->isMonday())<div class="calendar-week-number" title="Numer tygodnia">Tydz.<br>{{ $day->isoWeek() }}</div>@endif
                <div data-calendar-date="{{ $day->format('Y-m-d') }}" class="calendar-day {{ !$day->isSameMonth($month) ? 'outside' : '' }} {{ $day->isToday() ? 'today' : '' }} {{ $day->isSunday() ? 'sunday' : '' }}">
                    <div class="calendar-day-head">
                        <button type="button" class="calendar-day-number" data-calendar-new="{{ $canCreateCrmTasks ? 'task' : 'meeting' }}" data-date="{{ $day->format('Y-m-d') }}" title="{{ $canCreateCrmTasks ? 'Dodaj zadanie lub spotkanie' : 'Dodaj spotkanie' }}" aria-label="{{ $canCreateCrmTasks ? 'Dodaj zadanie lub spotkanie' : 'Dodaj spotkanie' }}: {{ $day->format('d.m.Y') }}">{{ $day->day }}<span class="calendar-mobile-label">{{ $day->locale('pl')->isoFormat('dddd') }}</span></button>
                        @if($dayTasks->count() + $dayPersonal->count())<span class="calendar-day-count">Wpisy: {{ $dayTasks->count() + $dayPersonal->count() }}</span>@endif
                    </div>
                    <div class="calendar-events">
                        @foreach($dayPersonal as $entry)
                            @php
                                $canOpenEntry = $entry->assigned_to === auth()->id() || auth()->user()->can('board.team.view');
                                $entryQuery = ['q' => $entry->title] + ($entry->assigned_to !== auth()->id() ? ['users' => [$entry->assigned_to]] : []);
                            @endphp
                            <a @if($canOpenEntry) href="{{ route('board.mine', $entryQuery) }}#board-task-{{ $entry->id }}" @endif class="calendar-event {{ $entry->calendar_kind === 'meeting' ? 'meeting' : 'priority-low' }} {{ $entry->status === 'done' ? 'done' : ($entry->due_date?->isBefore(today()) ? 'overdue' : '') }}" title="{{ $entry->title }} · {{ $entry->assignee?->name }} · {{ $statusLabels[$entry->status] }}">
                                <span class="calendar-event-title">{{ substr($entry->scheduled_time ?? '', 0, 5) }} · {{ $entry->title }}</span>
                                <span class="calendar-event-meta">{{ $entry->calendar_kind === 'meeting' ? 'Spotkanie' : 'Zadanie własne' }} · {{ $entry->assignee?->name }}</span>
                            </a>
                            @include('partials.google-calendar-task', ['googleTask' => $entry])
                        @endforeach
                        @foreach($dayTasks as $task)
                            @php
                                $taskUrl = $task->project ? route('projects.show', $task->project) : ($task->audit ? route('audits.show', $task->audit) : route('crm.index', ['tab' => 'tasks']));
                                $context = $task->project?->name ?? $task->audit?->title ?? $task->company?->name ?? 'Bez firmy';
                                $taskPeople = collect([$task->assignedUser])->merge($task->participants)->filter()->unique('id')->pluck('name')->implode(', ');
                            @endphp
                            <a href="{{ $taskUrl }}" class="calendar-event priority-{{ $task->priority }} {{ $task->status === 'done' ? 'done' : ($task->due_date?->isBefore(today()) ? 'overdue' : '') }}" title="{{ $task->title }} · {{ $taskPeople ?: 'Nieprzypisane' }} · {{ $statusLabels[$task->status] ?? $task->status }}">
                                <span class="calendar-event-title">{{ $task->scheduled_time ? substr($task->scheduled_time, 0, 5).' · ' : '' }}{{ $task->is_milestone ? '◆ ' : '' }}{{ $task->title }}</span>
                                <span class="calendar-event-meta">{{ $taskPeople ?: 'Nieprzypisane' }} · {{ $context }}</span>
                            </a>
                            @include('partials.google-calendar-task', ['googleTask' => $task])
                        @endforeach
                        @foreach($dayHrEvents as $event)
                            <a href="{{ $event['url'] }}" class="calendar-event {{ $event['class'] }}" title="{{ $event['title'] }} · {{ $event['meta'] }}">
                                <span class="calendar-event-title">{{ $event['title'] }}</span>
                                <span class="calendar-event-meta">{{ $event['meta'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="calendar-legend">
        @if($showTasks || $showProjects || $showAudits)
        <span><i class="calendar-dot" style="background:#DC2626"></i> wysoki priorytet</span>
        <span><i class="calendar-dot" style="background:#D97706"></i> średni priorytet</span>
        <span><i class="calendar-dot" style="background:#2563EB"></i> niski priorytet</span>
        <span><i class="calendar-dot" style="background:#16A34A"></i> wykonane</span>
        @endif
        @if($calendarEventFilters['show_trips'])<span><i class="calendar-dot" style="background:#7C3AED"></i> delegacja</span>@endif
        @if($showLeaves)<span><i class="calendar-dot" style="background:#0891B2"></i> urlop</span>@endif
        @if($showSickLeave)<span><i class="calendar-dot" style="background:#DB2777"></i> L4</span>@endif
        @if($showProjects || $showAudits)<span>◆ kamień milowy</span>@endif
    </div>
</section>
<dialog id="calendar-editor" class="board-dialog" aria-labelledby="calendar-editor-title" @if($errors->any()) data-reopen @endif>
    <form method="POST" action="{{ route('calendar.store') }}">
        @csrf
        <header><h2 id="calendar-editor-title">Dodaj zadanie lub spotkanie</h2><button type="button" data-calendar-close aria-label="Zamknij">×</button></header>
        @include('partials.google-calendar-assignment')
        @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
        <label>Rodzaj<select name="calendar_kind">@if($canCreateCrmTasks)<option value="task" @selected(old('calendar_kind') === 'task')>Zadanie CRM</option>@endif<option value="meeting" @selected(old('calendar_kind') === 'meeting')>Spotkanie</option></select></label>
        <label>Nazwa *<input name="title" required maxlength="255" value="{{ old('title') }}"></label>
        <div class="board-form-grid">
            <label>Data *<input type="date" name="due_date" required value="{{ old('due_date', today()->format('Y-m-d')) }}"></label>
            <label>Godzina *<input type="time" name="scheduled_time" required value="{{ old('scheduled_time') }}"></label>
        </div>
        @if($canCreateCrmTasks)
        <div data-crm-task-fields>
            @include('partials.task-status-notification')
            <div class="board-form-grid">
                <label>Przypisany<select name="assigned_to"><option value="">— brak —</option>@foreach($taskUsers as $person) @continue($person->hasRole('superadmin'))<option value="{{ $person->id }}" @selected((string)old('assigned_to',auth()->id())===(string)$person->id)>{{ $person->name }}</option>@endforeach</select></label>
                <label>Firma<select name="company_id"><option value="">— bez firmy —</option>@foreach($taskCompanies as $company)<option value="{{ $company->id }}" @selected((string)old('company_id')===(string)$company->id)>{{ $company->name }}</option>@endforeach</select></label>
            </div>
            <label>Szansa CRM<select name="crm_opportunity_id"><option value="">— bez powiązania —</option>@foreach($taskOpportunities as $opportunity)<option value="{{ $opportunity->id }}" data-company-id="{{ $opportunity->company_id }}" @selected((string)old('crm_opportunity_id')===(string)$opportunity->id)>{{ $opportunity->title }}</option>@endforeach</select></label>
            <div class="board-form-grid">
                <label>Priorytet<select name="priority">@foreach(['low'=>'Niski','medium'=>'Średni','high'=>'Wysoki'] as $value=>$label)<option value="{{ $value }}" @selected(old('priority','medium')===$value)>{{ $label }}</option>@endforeach</select></label>
                <label>Status<select name="status">@foreach(['todo'=>'To Do','in_progress'=>'W trakcie','done'=>'Zrobione'] as $value=>$label)<option value="{{ $value }}" @selected(old('status','todo')===$value)>{{ $label }}</option>@endforeach</select></label>
            </div>
        </div>
        @endif
        @if($canCreateCrmTasks)@include('partials.task-participant-picker')@endif
        <label>Opis<textarea name="description" rows="3" maxlength="10000">{{ old('description') }}</textarea></label>
        <p class="board-muted" data-calendar-task-note>Zadanie pojawi się w CRM i na Mojej tablicy. Uczestników, potwierdzenia wykonania i archiwizację obsłużysz tak samo jak przy innych zadaniach CRM.</p>
        <p class="board-muted" data-calendar-meeting-note>Spotkanie zostanie przypisane do Ciebie i pojawi się również na Mojej tablicy.</p>
        <footer><button type="button" data-calendar-close>Anuluj</button><button type="submit" class="board-primary">Zapisz</button></footer>
    </form>
</dialog>
@endsection
@push('scripts')
<script src="{{ asset('js/calendar-entry.js') }}?v=3" defer></script>
@endpush
