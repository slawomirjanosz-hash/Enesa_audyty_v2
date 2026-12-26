@extends('layouts.app')
@section('page-title', 'Edycja szablonu')
@push('styles')
@include('document-engine::style')
@endpush
@section('content')
<div class="de-workspace">
<header class="de-header"><div><a class="de-back" href="{{ route('document-engine.templates') }}">Wszystkie szablony</a><h1>{{ $template->name }}</h1><p>Pobierz plik Word, popraw układ i dodaj go jako kolejną wersję.</p></div></header>
@include('document-engine::flash')
<section class="de-card"><h2>Wersje szablonu</h2>@foreach($versions as $version)<div class="de-version-strip"><a class="de-btn" href="{{ route('document-engine.templates.download', [$template, $version]) }}">Pobierz Word · v{{ $version->number }}</a><span>{{ $version->created_at->format('d.m.Y H:i') }} · {{ $version->notes }}</span></div>@endforeach</section>
<section class="de-card"><h2>Dodaj poprawioną wersję</h2><form method="POST" action="{{ route('document-engine.templates.version', $template) }}" enctype="multipart/form-data" class="de-form">@csrf
@include('document-engine::template-upload', ['fields' => $versions->first()?->fields ?? []])
<div><button class="de-btn primary">Zapisz nową wersję szablonu</button></div></form></section>
<details class="de-card"><summary>Nazwa i dostępność</summary><form method="POST" action="{{ route('document-engine.templates.update', $template) }}" class="de-form">@csrf @method('PATCH')
<label>Nazwa<input name="name" value="{{ $template->name }}" required></label><label>Dostępność<select name="active"><option value="1" @selected($template->active)>Dostępny do nowych dokumentów</option><option value="0" @selected(!$template->active)>Wyłączony</option></select></label><div><button class="de-btn">Zapisz</button></div></form></details>
@include('document-engine::template-help')
</div>
@endsection
