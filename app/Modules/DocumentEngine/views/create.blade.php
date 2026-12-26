@extends('layouts.app')
@section('page-title','Przygotuj dokument')
@push('styles')
@include('document-engine::style')
@endpush
@section('content')
<div class="de-workspace">
<header class="de-header"><div>@include('document-engine::back')<h1>Przygotuj dokument</h1><p>Wybierz szablon i uzupełnij treść. Układ dokumentu jest już przygotowany.</p></div></header>
@include('document-engine::flash')
<section class="de-card">
<form method="GET" class="de-form"><input type="hidden" name="subject_type" value="{{ $subject->subject_type }}"><input type="hidden" name="subject_id" value="{{ $subject->subject_id }}">
<label>Szablon<select name="template" onchange="this.form.submit()">@foreach($templates as $item)<option value="{{ $item->id }}" @selected($item->id === $template?->id)>{{ $item->name }}</option>@endforeach</select></label><noscript><button class="de-btn">Wybierz</button></noscript></form>
</section>
@if($version)
<form method="POST" action="{{ route('document-engine.store') }}" class="de-card de-form">@csrf
<input type="hidden" name="subject_type" value="{{ $subject->subject_type }}"><input type="hidden" name="subject_id" value="{{ $subject->subject_id }}">
<input type="hidden" name="template_version_id" value="{{ $version->id }}">
<label>Nazwa dokumentu w sprawie<input name="title" value="{{ old('title', $template->name) }}" required maxlength="255"></label>
@include('document-engine::fields', ['fields' => $version->fields, 'payload' => []])
<div class="de-actions"><button class="de-btn primary">Przygotuj DOCX i PDF</button><span>Powstanie projekt do Twojego sprawdzenia.</span></div>
</form>
@else<div class="de-card">Brak dostępnych szablonów. Administrator może dodać szablon w panelu dokumentów.</div>@endif
</div>
@endsection
