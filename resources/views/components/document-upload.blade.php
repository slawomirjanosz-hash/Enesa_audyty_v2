@props(['action', 'folderField', 'folderId' => null, 'folderName' => 'Dokumenty bez katalogu'])
@include('documents.tree-assets')
<form method="POST" enctype="multipart/form-data" action="{{ $action }}" class="document-upload" data-document-upload>@csrf
    <input type="hidden" name="{{ $folderField }}" value="{{ $folderId }}">
    <input type="file" name="files[]" multiple hidden accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.zip" data-document-upload-input aria-label="Wybierz pliki do katalogu: {{ $folderName }}">
    <button type="button" class="document-tree-button document-upload-button" data-document-upload-pick title="Wgraj pliki do: {{ $folderName }} (do 20 plików, maks. 20 MB na plik)" aria-label="Wgraj pliki do katalogu: {{ $folderName }}"><i class="ti ti-upload" aria-hidden="true"></i></button>
    <span role="status" class="document-upload-status" data-document-upload-status></span>
</form>
