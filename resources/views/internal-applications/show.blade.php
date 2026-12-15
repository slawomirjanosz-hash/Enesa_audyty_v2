@extends('layouts.app')
@section('title', $application->name)
@section('content')
@include('internal-applications.styles')
<div class="fp">
    <div class="fp-head"><h1>{{ $application->name }}</h1><a class="fp-btn" href="{{ route('internal-applications.index') }}">Wszystkie aplikacje</a></div>
    <p class="fp-muted">Dane i wyliczenia są tymczasowe — po opuszczeniu lub odświeżeniu tej strony zostaną utracone.</p>
    <iframe class="ia-frame" title="{{ $application->name }}" sandbox="allow-scripts allow-downloads allow-modals" referrerpolicy="no-referrer" srcdoc="{{ $application->html_content }}"></iframe>
</div>
@endsection
