@props(['scope', 'heading' => 'Katalogi'])
@include('documents.tree-assets')
<div class="document-tree" data-document-tree="{{ $scope }}-{{ auth()->id() }}">
    <div class="document-tree-toolbar"><strong><i class="ti ti-folders" aria-hidden="true"></i> {{ $heading }}</strong><div>
        {{ $actions ?? '' }}
        <button type="button" class="document-tree-button" data-document-tree-expand><i class="ti ti-folders" aria-hidden="true"></i> Rozwiń katalogi</button>
        <button type="button" class="document-tree-button" data-document-tree-collapse><i class="ti ti-folder" aria-hidden="true"></i> Zwiń katalogi</button>
    </div></div>
    <div role="status" aria-live="polite" data-document-move-status></div>
    {{ $slot }}
</div>
