@once
@include('partials.image-preview')
<link rel="stylesheet" href="{{ asset('css/pdf-preview.css') }}?v={{ filemtime(public_path('css/pdf-preview.css')) }}">
<link rel="stylesheet" href="{{ asset('css/task-modal-scroll.css') }}?v={{ filemtime(public_path('css/task-modal-scroll.css')) }}">
<div id="pdf-modal" data-task-modal role="dialog" aria-modal="true" aria-labelledby="pdf-modal-title" style="display:none">
    <div class="pdf-preview-window">
        <header class="pdf-preview-header"><span id="pdf-modal-title">Podgląd PDF</span><div class="pdf-preview-actions"><a id="pdf-modal-download" hidden>Pobierz PDF</a><button type="button" data-pdf-close aria-label="Zamknij podgląd PDF">×</button></div></header>
        <div id="pdf-canvas-container" aria-live="polite"></div>
    </div>
</div>
@vite('resources/js/pdf-library.js')
<script src="{{ asset('js/pdf-page-renderer.js') }}?v={{ filemtime(public_path('js/pdf-page-renderer.js')) }}" defer></script>
<script src="{{ asset('js/pdf-preview.js') }}?v={{ filemtime(public_path('js/pdf-preview.js')) }}" defer></script>
<script src="{{ asset('js/task-modal-scroll.js') }}?v={{ filemtime(public_path('js/task-modal-scroll.js')) }}" defer></script>
@endonce
