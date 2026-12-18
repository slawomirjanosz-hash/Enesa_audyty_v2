@extends('layouts.app')
@section('title', 'Lista obecności — '.$employee->name)
@section('page-title','Lista obecności')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/attendance.css') }}">
@endpush
@section('content')
<div class="calendar-header"><div><h1>Lista obecności</h1><p>{{ $employee->name }} · wszystkie miesiące</p></div><div class="calendar-actions">
    <a class="calendar-btn" href="{{ route('calendar.index') }}"><i class="ti ti-calendar"></i> Kalendarz</a>
    <a class="calendar-btn" href="{{ route('hr.index',['tab'=>'attendance']) }}">HR</a>
    <a class="calendar-btn" href="{{ route('hr.attendance.show',['user_id'=>$employee->id,'print'=>1]) }}" target="_blank" rel="noopener"><i class="ti ti-printer"></i> Drukuj wszystkie miesiące</a>
    @if($canTeam)<form method="GET"><label class="attendance-label">Pracownik <select class="calendar-filter" name="user_id" onchange="this.form.submit()">@foreach($employees as $person)<option value="{{ $person->id }}" @selected($employee->id===$person->id)>{{ $person->name }}</option>@endforeach</select></label></form>@endif
</div></div>
@if(session('success'))<p role="status">{{ session('success') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@if($errors->attendance->any())<p role="alert">{{ $errors->attendance->first() }}</p>@endif
@if($canTeam)
<details class="attendance-settings" @if($errors->any()) open @endif><summary>Ustawienia czasu pracy pracownika</summary>
<form method="POST" action="{{ route('hr.attendance.settings',$employee) }}">@csrf @method('PUT')
@include('settings.users.attendance-fields',['prefix'=>'attendance'])
<button class="calendar-btn">Zapisz ustawienia</button></form></details>
@endif
<details class="attendance-settings" id="attendance-editor" @if($errors->attendance->any()) open @endif><summary>Dodaj lub popraw wpis obecności</summary>
<form id="attendance-form" data-hours-url="{{ route('hr.attendance.hours') }}" method="POST" action="{{ route('hr.attendance.store') }}">@csrf
<input type="hidden" name="user_id" value="{{ $employee->id }}"><input type="hidden" name="attendance_sheet" value="1">
<div class="attendance-form-grid">
<label>Data<input type="date" name="work_date" value="{{ old('work_date',today()->toDateString()) }}" required></label>
<label>Status<select name="status">@foreach(\App\Services\HrAttendanceService::STATUSES as $value=>$label)<option value="{{ $value }}" @selected(old('status')===$value)>{{ $label }}</option>@endforeach</select></label>
<label>Od godziny<input type="time" name="started_at" value="{{ old('started_at', $defaultHours['started_at']) }}"></label>
<label>Do godziny<input type="time" name="finished_at" value="{{ old('finished_at', $defaultHours['finished_at']) }}"></label>
</div><label>Uwagi<input name="notes" maxlength="2000" value="{{ old('notes') }}"></label><button class="calendar-btn">Zapisz wpis</button></form></details>
<p class="attendance-hint">Godziny automatyczne są uzupełniane do bieżącego dnia. Kolejne miesiące dopisują się do tej listy. Własne korekty i dni wolne ustalone w firmie można wpisać ręcznie.</p>
@foreach($sheets as $sheet)
<details class="attendance-month" id="month-{{ $sheet['month']->format('Y-m') }}" @if($loop->first) open @endif>
<summary><strong>{{ $sheet['month']->locale('pl')->translatedFormat('F Y') }}</strong><span>Praca: {{ number_format($sheet['work']/60,2,',',' ') }} h · urlop: {{ number_format($sheet['leave']/60,2,',',' ') }} h</span></summary>
<div class="attendance-month-toolbar"><a class="calendar-btn" href="{{ route('hr.attendance.show',['user_id'=>$employee->id,'print'=>1,'month'=>$sheet['month']->format('Y-m')]) }}" target="_blank" rel="noopener"><i class="ti ti-printer"></i> Drukuj miesiąc</a></div>
<div class="attendance-table-wrap"><table class="attendance-table"><thead><tr><th>Dzień</th><th>Od</th><th>Do</th><th>Status</th><th>Godziny</th><th>Uwagi</th><th data-sortable="false">Akcje</th></tr></thead><tbody>@include('hr.attendance.rows')</tbody></table></div>
</details>
@endforeach
@endsection
@push('scripts')
<script src="{{ asset('js/hr-attendance-hours.js') }}?v=2" defer></script>
<script>
const attendanceSettings = @js($settings);
Object.entries(attendanceSettings).forEach(([key,value])=>{const field=document.getElementById('attendance_'+key);if(field)field.value=value;});
const attendanceMonth = document.getElementById(location.hash.slice(1));
if(attendanceMonth?.classList.contains('attendance-month')) attendanceMonth.open = true;
function editAttendance(values){const editor=document.getElementById('attendance-editor');editor.open=true;const form=document.getElementById('attendance-form');Object.entries(values).forEach(([name,value])=>{if(form.elements[name])form.elements[name].value=value||'';});editor.scrollIntoView({behavior:'smooth',block:'center'});}
</script>
@endpush
