@extends('layouts.app')
@section('title', $application->name)
@section('content')
@include('internal-applications.styles')
<div class="fp">
    <div class="fp-head"><h1>{{ $application->name }}</h1><div class="ia-actions"><a class="fp-btn" href="{{ route('internal-applications.index') }}">Zarządzaj aplikacjami</a>@if($canManage)<a class="fp-btn primary" href="{{ route('internal-applications.index') }}#add-application"><i class="ti ti-upload" aria-hidden="true"></i> Wgraj HTML</a>@endif</div></div>
    <p class="fp-muted">Dane i wyliczenia są tymczasowe — po opuszczeniu lub odświeżeniu tej strony zostaną utracone.</p>
    <iframe class="ia-frame" title="{{ $application->name }}" sandbox="allow-scripts allow-downloads allow-modals" referrerpolicy="no-referrer" srcdoc="{{ $application->html_content }}"></iframe>
</div>
@endsection
