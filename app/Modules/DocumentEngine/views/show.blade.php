@extends('layouts.app')
@section('page-title', $document->title)
@push('styles')
@include('document-engine::style')
@include('partials.work-indicator-style')
@endpush
@section('content')
<div class="de-workspace">
<header class="de-header"><div>@include('document-engine::back')<h1>{{ $document->title }}</h1><p>{{ $version->templateVersion->template->name }} · wersja dokumentu {{ $version->number }} · szablon {{ $version->templateVersion->number }}</p></div><span class="de-pill">{{ $version->isApproved() ? 'Zatwierdzony' : ($version->status === 'ready' ? 'Do sprawdzenia' : (in_array($version->status,['queued','rendering']) ? 'Przygotowywanie plików' : 'Wymaga poprawy')) }}</span></header>
@include('document-engine::flash')
<div class="de-version-strip"><strong>Historia wersji</strong>@foreach($versions as $item)<a class="de-btn" href="{{ route('document-engine.show', [$document, 'version' => $item->id]) }}" @if($item->id === $version->id) aria-current="page" @endif>v{{ $item->number }} · {{ $item->created_at->format('d.m H:i') }}</a>@endforeach</div>
@if(count($version->missing_fields))
<div class="de-notice"><strong>Przed zatwierdzeniem uzupełnij dane</strong><ul>@foreach($version->missing_fields as $missing)<li>{{ $missing }}</li>@endforeach</ul></div>
@endif
@if($version->status === 'ready')
<div class="de-actions de-card">
<a class="de-btn" href="{{ route('document-engine.download', [$document, $version, 'docx']) }}">Pobierz Word</a>
<a class="de-btn" href="{{ route('document-engine.download', [$document, $version, 'pdf', 'download' => 1]) }}">Pobierz PDF</a>
<a class="de-btn" href="{{ route('document-engine.download', [$document, $version, 'pdf']) }}" target="_blank" rel="noopener">Otwórz PDF</a>
@if(!$version->isApproved())<span>Projekt roboczy — sprawdź treść przed użyciem.</span>@endif
</div>
<section class="de-card de-preview"><h2>Podgląd dokumentu</h2><iframe title="Podgląd PDF — {{ $document->title }}" src="{{ route('document-engine.download', [$document, $version, 'pdf']) }}"></iframe></section>
@elseif(in_array($version->status, ['queued','rendering']))
<section class="de-card" data-document-pending><div class="order-work-indicator" role="status" aria-live="polite" aria-busy="true"><span class="order-work-spinner" aria-hidden="true"></span><div><h2>Przygotowujemy pliki</h2><p><strong>{{ $version->status === 'queued' ? 'Pliki czekają na przygotowanie' : 'Tworzymy pliki Word i PDF' }}</strong></p><p>Dokument pojawi się tutaj automatycznie. Możesz w tym czasie wrócić do sprawy.</p></div></div></section>
<script src="{{ asset('js/document-engine.js') }}" defer></script>
@else<div class="de-notice">{{ $version->error }}</div>@endif
@can('generated-documents.manage', $document)
@if($versions->first()->id === $version->id)
@if($version->status === 'ready' && !count($version->missing_fields) && !$version->isApproved())
<form method="POST" action="{{ route('document-engine.approve', [$document, $version]) }}" class="de-card de-form">@csrf
<h2>Zatwierdzenie dokumentu</h2><label class="de-check"><input type="checkbox" name="confirmed" value="1" required> Sprawdziłem treść, dane stron i podgląd tej wersji dokumentu.</label>
<div><button class="de-btn primary">Zatwierdź wersję {{ $version->number }}</button></div><small>Zatwierdzenie nie wysyła dokumentu. Wysyłkę wykonujesz osobno w korespondencji sprawy.</small></form>
@endif
<details class="de-card"><summary>Popraw treść i przygotuj kolejną wersję</summary>
<form method="POST" action="{{ route('document-engine.revise', $document) }}" class="de-form">@csrf<input type="hidden" name="base_version_id" value="{{ $version->id }}">
<p>Poprzednie pliki pozostaną w historii. Nowa wersja będzie wymagać ponownego zatwierdzenia.</p>
@include('document-engine::fields', ['fields' => $version->templateVersion->fields, 'payload' => $version->payload])
<div><button class="de-btn primary">Zapisz kolejną wersję</button></div></form></details>
@endif
@endcan
</div>
@endsection
