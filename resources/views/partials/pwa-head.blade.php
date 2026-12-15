<link rel="manifest" href="{{ route('pwa.manifest', [], false) }}">
<meta name="theme-color" content="{{ $appBrand?->primaryColor() ?? '#1A4D3A' }}">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="{{ $appBrand?->short_name ?: $appBrand?->name ?: config('app.name') }}">
<link rel="apple-touch-icon" sizes="180x180" href="{{ route('pwa.icon', ['size' => 180, 'v' => $appBrand?->updated_at?->timestamp ?? 1], false) }}">
<link rel="stylesheet" href="{{ asset('css/mobile-app.css') }}?v={{ filemtime(public_path('css/mobile-app.css')) }}">
<script src="{{ asset('js/pwa.js') }}?v={{ filemtime(public_path('js/pwa.js')) }}" defer></script>
<script src="{{ asset('js/mobile-app.js') }}?v={{ filemtime(public_path('js/mobile-app.js')) }}" defer></script>
<link rel="stylesheet" href="{{ asset('css/task-modal-scroll.css') }}?v={{ filemtime(public_path('css/task-modal-scroll.css')) }}">
<script src="{{ asset('js/task-modal-scroll.js') }}?v={{ filemtime(public_path('js/task-modal-scroll.js')) }}" defer></script>
