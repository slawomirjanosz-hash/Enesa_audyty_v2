@once
<link rel="stylesheet" href="{{ asset('css/image-preview.css') }}?v={{ filemtime(public_path('css/image-preview.css')) }}">
<div id="image-modal" data-task-modal role="dialog" aria-modal="true" aria-labelledby="image-modal-title" style="display:none">
    <div class="image-preview-window">
        <header class="image-preview-header"><span id="image-modal-title">Podgląd zdjęcia</span><div class="image-preview-actions"><span data-image-counter></span><a data-image-download>Pobierz</a><button type="button" data-image-close aria-label="Zamknij podgląd zdjęcia">×</button></div></header>
        <div class="image-preview-body">
            <button type="button" class="image-preview-arrow previous" data-image-previous aria-label="Poprzednie zdjęcie">‹</button>
            <div class="image-preview-stage" data-image-stage><p data-image-status role="status" aria-live="polite"></p><img data-image-display hidden alt=""></div>
            <button type="button" class="image-preview-arrow next" data-image-next aria-label="Następne zdjęcie">›</button>
        </div>
        <div class="image-preview-caption">Strzałki ← → zmieniają zdjęcie · Esc zamyka podgląd</div>
    </div>
</div>
<script src="{{ asset('js/image-preview.js') }}?v={{ filemtime(public_path('js/image-preview.js')) }}" defer></script>
<link rel="stylesheet" href="{{ asset('css/upload-busy.css') }}?v={{ filemtime(public_path('css/upload-busy.css')) }}">
<script src="{{ asset('js/upload-busy.js') }}?v={{ filemtime(public_path('js/upload-busy.js')) }}" defer></script>
@endonce
