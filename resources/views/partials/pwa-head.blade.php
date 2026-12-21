<link rel="manifest" href="{{ route('pwa.manifest', [], false) }}">
<meta name="theme-color" content="{{ $appBrand?->primaryColor() ?? '#1A4D3A' }}">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="{{ $appBrand?->short_name ?: $appBrand?->name ?: config('app.name') }}">
<link rel="apple-touch-icon" sizes="180x180" href="{{ route('pwa.icon', ['size' => 180, 'v' => $appBrand?->brandingVersion() ?? '1'], false) }}">
<link rel="stylesheet" href="{{ asset('css/mobile-app.css') }}?v={{ filemtime(public_path('css/mobile-app.css')) }}">
<script src="{{ asset('js/pwa.js') }}?v={{ filemtime(public_path('js/pwa.js')) }}" defer></script>
<script src="{{ asset('js/mobile-app.js') }}?v={{ filemtime(public_path('js/mobile-app.js')) }}" defer></script>
<link rel="stylesheet" href="{{ asset('css/task-modal-scroll.css') }}?v={{ filemtime(public_path('css/task-modal-scroll.css')) }}">
<script src="{{ asset('js/task-modal-scroll.js') }}?v={{ filemtime(public_path('js/task-modal-scroll.js')) }}" defer></script>

@if($appBrand?->logoBackgroundColor())
<link rel="icon" type="image/png" sizes="32x32" href="{{ route('pwa.icon', ['size' => 32, 'v' => $appBrand->brandingVersion()], false) }}">
<link rel="icon" type="image/png" sizes="192x192" href="{{ route('pwa.icon', ['size' => 192, 'v' => $appBrand->brandingVersion()], false) }}">
@if(request()->routeIs('home', 'login', 'pwa.install'))
<meta property="og:type" content="website">
<meta property="og:title" content="{{ $appBrand->name }}">
<meta property="og:description" content="Panel obsługi firmy {{ $appBrand->name }}.">
<meta property="og:url" content="{{ route('home') }}">
<meta property="og:image" content="{{ route('pwa.icon', ['size' => 512, 'v' => $appBrand->brandingVersion()]) }}">
<meta property="og:image:width" content="512">
<meta property="og:image:height" content="512">
<meta property="og:image:alt" content="Logo {{ $appBrand->name }}">
<meta name="twitter:card" content="summary">
<meta name="twitter:title" content="{{ $appBrand->name }}">
<meta name="twitter:image" content="{{ route('pwa.icon', ['size' => 512, 'v' => $appBrand->brandingVersion()]) }}">
@endif
@endif
