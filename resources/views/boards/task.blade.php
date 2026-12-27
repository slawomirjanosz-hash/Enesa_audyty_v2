@extends('layouts.app')
@section('title', $entry->title)
@section('page-title', 'Zadanie')
@push('styles')
<link rel="stylesheet" href="{{asset('css/board.css')}}">
<link rel="stylesheet" href="{{asset('css/calendar-controls.css')}}">
<style>.task-detail{max-width:850px;margin:0 auto}.task-detail .board-toolbar{flex-wrap:wrap}.task-detail h1{font-size:23px;overflow-wrap:anywhere}.task-detail .board-description{max-height:none;overflow:visible;white-space:pre-wrap;font-size:15px;line-height:1.7;overflow-wrap:anywhere;margin:20px 0 28px}.task-detail .board-card-meta{margin:18px 0}.task-detail .task-detail-people{display:flex;flex-direction:column;gap:7px}.task-detail .task-detail-actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:18px}</style>
@endpush
@section('content')
@php
    $detailIsBoard = $detail instanceof \App\Models\BoardTask;
    $detailCanStatus = $detailIsBoard ? app(\App\Services\BoardAccessService::class)->changeStatus(auth()->user(),$detail) : auth()->user()->can('changeStatus',$detail);
    $detailRevision = $detailIsBoard ? $detail->revision : $detail->board_revision;
    $ownStatus = isset(($detail->completion_confirmations ?? [])[auth()->id()]) ? 'done' : $detail->status;
@endphp
<div class="task-detail task-board" data-board>
    <p data-board-message hidden role="status"></p>
    <header class="board-toolbar"><h1>{{$entry->title}}</h1><a class="calendar-btn" href="{{$returnUrl}}" data-task-back><i class="ti ti-arrow-left" aria-hidden="true"></i> Wróć</a></header>
    <article class="board-card" data-card="{{$detail->id}}" data-revision="{{$detailRevision}}" data-status="{{$detail->status}}" data-status-url="{{$detailIsBoard ? route('board.status',$detail) : route('board.crm.status',$detail)}}">
        @if($owner)<p class="board-muted">{{$owner->number}} · {{$owner->name ?? $owner->title}}</p>@endif
        <div class="board-card-meta">
            <span><strong>Termin:</strong> {{$entry->due_date?->format('d.m.Y') ?? 'Nie podano'}} {{substr((string)$entry->scheduled_time,0,5)}}</span>
            <span><strong>Status:</strong> {{['todo'=>'To Do','in_progress'=>'W trakcie','done'=>'Zrobione'][$detail->status] ?? $detail->status}}</span>
        </div>
        @if($entry instanceof \App\Models\Task)
            <div class="board-card-meta">
                <span><strong>Firma:</strong> {{$entry->company?->name ?? 'Brak powiązania'}}</span>
                <span><strong>Szansa CRM:</strong> {{$entry->crmOpportunity?->title ?? 'Brak powiązania'}}</span>
                <span><strong>Priorytet:</strong> {{['low'=>'Niski','medium'=>'Średni','high'=>'Wysoki'][$entry->priority] ?? 'Nie podano'}}</span>
            </div>
        @endif
        <h2 style="font-size:16px;margin-top:24px">Opis zadania</h2>
        <p class="board-description">{{$entry->description ?: 'Brak opisu.'}}</p>
        @if($detailCanStatus)
            <label class="board-status-label">Mój status<select data-card-status aria-label="Mój status zadania">@foreach(['todo'=>'To Do','in_progress'=>'W trakcie','done'=>'Zrobione'] as $value=>$text)<option value="{{$value}}" @selected($ownStatus===$value)>{{$text}}</option>@endforeach</select></label>
        @endif
        <details style="margin-top:20px"><summary>Wykonawcy i potwierdzenia ({{$people->count()}})</summary>
            @include('partials.task-confirmations',['completionTask'=>$detail])
        </details>
        <div class="task-detail-actions">
            @include('partials.google-calendar-task', ['googleTask' => $entry])
            @if($owner)<a class="calendar-btn" href="{{route($owner instanceof \App\Models\Project ? 'projects.show' : 'audits.show',[$owner,'tab'=>'tasks'])}}">{{$owner instanceof \App\Models\Project ? 'Otwórz projekt' : 'Otwórz audyt'}}</a>@endif
        </div>
    </article>
</div>
@endsection

@push('scripts')<script src="{{asset('js/board.js')}}" defer></script>@endpush
