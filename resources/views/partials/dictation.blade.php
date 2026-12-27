@once
<link rel="stylesheet" href="{{ asset('css/dictation.css') }}?v={{ filemtime(public_path('css/dictation.css')) }}">
@php
    $dictationEndpoint = null;
    if (config('dictation.enabled')) {
        if (auth()->check()) $dictationEndpoint = route('dictation.store');
        elseif (request()->routeIs('public.survey.show', 'orders.survey.public')) $dictationEndpoint = \Illuminate\Support\Facades\URL::temporarySignedRoute('dictation.store', now()->addMinutes(30), ['guest' => hash('sha256', session()->getId())]);
    }
@endphp
<script id="dictation-config" type="application/json">{!! json_encode(['endpoint' => $dictationEndpoint], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
<script src="{{ asset('js/dictation-transport.js') }}?v={{ filemtime(public_path('js/dictation-transport.js')) }}" defer></script>
<script src="{{ asset('js/dictation.js') }}?v={{ filemtime(public_path('js/dictation.js')) }}" defer></script>
@endonce
