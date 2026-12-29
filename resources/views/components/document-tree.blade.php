@props(['scope', 'heading' => 'Katalogi'])
@include('documents.tree-assets')
<div class="document-tree" data-document-tree="{{ $scope }}-{{ auth()->id() }}">
    <div class="document-tree-toolbar"><strong><i class="ti ti-folders" aria-hidden="true"></i> {{ $heading }}</strong><div>
        {{ $actions ?? '' }}
        @if(auth()->user()?->hasAnyRole(['client_admin','client_user']) === false)
        <form method="GET" action="{{ route('documents.download-selected') }}" class="document-bulk-toolbar" data-document-bulk-form data-document-bulk-limit="{{ \App\Services\DocumentArchive::MAX_FILES }}">
            <span data-document-bulk-count role="status" aria-live="polite">Zaznaczono: 0</span>
            <span data-document-bulk-payload></span>
            <button type="submit" class="document-tree-button" data-document-bulk-download disabled title="Pobierz zaznaczone pliki jako ZIP"><i class="ti ti-download" aria-hidden="true"></i> Pobierz zaznaczone</button>
            <button type="button" class="document-tree-button" data-document-bulk-clear disabled>Wyczyść zaznaczenie</button>
        </form>
        @endif
        <button type="button" class="document-tree-button" data-document-tree-expand><i class="ti ti-folders" aria-hidden="true"></i> Rozwiń katalogi</button>
        <button type="button" class="document-tree-button" data-document-tree-collapse><i class="ti ti-folder" aria-hidden="true"></i> Zwiń katalogi</button>
    </div></div>
    <div role="status" aria-live="polite" data-document-move-status></div>
    <div role="status" aria-live="polite" data-document-bulk-message></div>
    {{ $slot }}
</div>
