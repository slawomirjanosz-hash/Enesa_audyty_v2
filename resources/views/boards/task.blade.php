@extends('layouts.app')
@section('title', $entry->title)
@section('page-title', 'Zadanie')
@push('styles')
<link rel="stylesheet" href="{{asset('css/board.css')}}">
<link rel="stylesheet" href="{{asset('css/calendar-controls.css')}}">
<style>.task-detail{max-width:850px;margin:0 auto}.task-detail .board-toolbar{flex-wrap:wrap}.task-detail h1{font-size:23px;overflow-wrap:anywhere}.task-detail .board-description{max-height:none;font-size:14px}.task-detail .board-card-meta{margin:18px 0}.task-detail .task-detail-people{display:flex;flex-direction:column;gap:7px}.task-detail .task-detail-actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:18px}</style>
@endpush
@section('content')
<div class="task-detail">
    <header class="board-toolbar"><h1>{{$entry->title}}</h1><a class="calendar-btn" href="{{route('board.mine')}}">Moja tablica</a></header>
    <article class="board-card">
        @if($owner)<p class="board-muted">{{$owner->number}} · {{$owner->name ?? $owner->title}}</p>@endif
        <div class="board-card-meta">
            <span><strong>Termin:</strong> {{$entry->due_date?->format('d.m.Y') ?? 'Nie podano'}} {{substr((string)$entry->scheduled_time,0,5)}}</span>
            <span><strong>Status:</strong> {{['todo'=>'Do zrobienia','in_progress'=>'W trakcie','done'=>'Zrobione'][$detail->status] ?? $detail->status}}</span>
        </div>
        @if($entry->description)<p class="board-description">{{$entry->description}}</p>@endif
        <div class="task-detail-people">
            @foreach($people as $person)<span>{{$person->name}}</span>@endforeach
        </div>
        <p class="board-muted" style="margin-top:14px">Wyznaczył(a): {{$entry->createdBy?->name ?? 'Brak informacji'}}</p>
        <div class="task-detail-actions">
            @include('partials.google-calendar-task', ['googleTask' => $entry])
            @if($owner)<a class="calendar-btn" href="{{route($owner instanceof \App\Models\Project ? 'projects.show' : 'audits.show',[$owner,'tab'=>'tasks'])}}">{{$owner instanceof \App\Models\Project ? 'Otwórz projekt' : 'Otwórz audyt'}}</a>@endif
        </div>
    </article>
</div>
@endsection
