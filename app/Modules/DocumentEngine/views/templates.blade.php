@extends('layouts.app')
@section('page-title','Szablony dokumentów')
@push('styles')
@include('document-engine::style')
@endpush
@section('content')
<div class="de-workspace">
<header class="de-header"><div>@include('document-engine::back')<h1>Szablony dokumentów</h1><p>Wygląd ustalasz w Wordzie. Każda aktualizacja zachowuje poprzednią wersję.</p></div></header>
@include('document-engine::flash')
<div class="assistant-tiles">@foreach($templates as $template)<a class="assistant-tile" href="{{ route('document-engine.templates.edit', $template) }}"><i class="ti ti-file-type-docx"></i><h2>{{ $template->name }}</h2><p>{{ $template->active ? 'Dostępny' : 'Wyłączony' }} · {{ $template->versions->count() }} wersji</p><span>Edytuj szablon →</span></a>@endforeach</div>
<details class="de-card"><summary>Dodaj nowy szablon</summary><form method="POST" action="{{ route('document-engine.templates.store') }}" enctype="multipart/form-data" class="de-form">@csrf
<label>Nazwa<input name="name" required maxlength="255"></label><label>Identyfikator<input name="key" required pattern="[a-z][a-z0-9-]*" placeholder="np. zawiadomienie-wierzyciela"></label>
@include('document-engine::template-upload', ['fields' => []])
<div><button class="de-btn primary">Dodaj szablon</button></div></form></details>
@include('document-engine::template-help')
</div>
@endsection
