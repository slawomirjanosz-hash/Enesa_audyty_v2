@once
<link rel="stylesheet" href="{{ asset('css/dictation.css') }}?v={{ filemtime(public_path('css/dictation.css')) }}">
<script src="{{ asset('js/dictation.js') }}?v={{ filemtime(public_path('js/dictation.js')) }}" defer></script>
@endonce
