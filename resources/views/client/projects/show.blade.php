@extends('layouts.client')
@section('title', 'Harmonogram projektu')
@section('page-title', 'Harmonogram projektu')
@section('content')
@include('client.projects.styles')
<div class="client-projects">
    <div class="app-search-header"><div><p class="description" style="margin-bottom:4px">{{ $project->number }}</p><h1>{{ $project->name }}</h1></div><div class="app-search-toolbar"><a class="btn-secondary" href="{{ route('client.projects.index') }}"><i class="ti ti-arrow-left" aria-hidden="true"></i> Wróć do projektów</a></div></div>
    <p class="description">Harmonogram projektu · podgląd terminów i postępu prac.</p>
    <div class="card">
        <div class="schedule-tools"><strong>Harmonogram</strong>@foreach(['Day'=>'Dzień','Week'=>'Tydzień','Month'=>'Miesiąc'] as $mode=>$label)<button type="button" class="btn-secondary {{ $mode === 'Week' ? 'active' : '' }}" data-client-gantt-mode="{{ $mode }}" aria-pressed="{{ $mode === 'Week' ? 'true' : 'false' }}">{{ $label }}</button>@endforeach<span class="readonly">Tylko podgląd</span></div>
        @if($timelineItems->isNotEmpty())<div id="client-project-gantt" class="chart"></div>@endif
        @include('client.projects.tasks')
    </div>
</div>
@endsection
@push('styles')
<link rel="stylesheet" href="{{ asset('vendor/frappe-gantt/frappe-gantt.css') }}">
@endpush
@push('scripts')
<script src="{{ asset('vendor/frappe-gantt/frappe-gantt.min.js') }}"></script>
<script src="{{ asset('js/project-gantt-colors.js') }}?v=1"></script>
<script>
(() => {
    const element = document.getElementById('client-project-gantt');
    if (!element) return;
    const items = @json($timelineItems);
    function render(mode) {
        if (typeof Gantt === 'undefined') { element.textContent = 'Wykres jest niedostępny. Harmonogram znajdziesz w tabeli poniżej.'; return; }
        element.replaceChildren();
        new Gantt('#client-project-gantt', items, {view_mode:mode, readonly:true, language:'en'});
        window.ProjectGanttColors?.apply(element);
    }
    render('Week');
    document.querySelectorAll('[data-client-gantt-mode]').forEach(button => button.addEventListener('click', () => {
        render(button.dataset.clientGanttMode);
        document.querySelectorAll('[data-client-gantt-mode]').forEach(item => { item.classList.toggle('active', item === button); item.setAttribute('aria-pressed', String(item === button)); });
    }));
})();
</script>
@endpush
