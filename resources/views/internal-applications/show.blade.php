@extends('layouts.app')
@section('title', $application->name)
@section('content')
@include('internal-applications.styles')
<div class="fp">
    <div class="fp-head"><h1>{{ $application->name }}</h1><div class="ia-actions"><a class="fp-btn" href="{{ route('internal-applications.index') }}">Zarządzaj aplikacjami</a>@if($canManage)<a class="fp-btn primary" href="{{ route('internal-applications.index') }}#add-application"><i class="ti ti-upload" aria-hidden="true"></i> Wgraj HTML</a>@endif</div></div>
    <p class="fp-muted" id="internalApplicationStateStatus" role="status">Ustawienia są zapamiętywane w tej przeglądarce, osobno dla Twojego konta i aplikacji. Nie są synchronizowane między urządzeniami. Ważne symulacje zapisuj także do pliku.</p>
    <iframe id="internalApplicationFrame" data-weather-url="{{ route('internal-applications.data.weather', $application) }}" data-price-url="{{ route('internal-applications.data.price', $application) }}" data-state-key="enesa:internal-application:v1:{{ auth()->id() }}:{{ $application->id }}" class="ia-frame" title="{{ $application->name }}" sandbox="allow-scripts allow-downloads allow-modals" referrerpolicy="no-referrer" srcdoc="{{ $application->html_content . '<script src="' . (asset('js/internal-application-state-client.js') . '?v=' . filemtime(public_path('js/internal-application-state-client.js'))) . '"></script>' }}"></iframe>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/internal-application-state-host.js') . '?v=' . filemtime(public_path('js/internal-application-state-host.js')) }}"></script>
@endpush
