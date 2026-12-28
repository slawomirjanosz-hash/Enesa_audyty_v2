@props(['action', 'folderField', 'folderId' => null, 'folderName' => 'Folder główny', 'accept' => null, 'uploadTitle' => null, 'maxFileMb' => null])
@php($maxFileMb ??= (int) (config('documents.workspace_upload_max_kb') / 1024))
@include('documents.tree-assets')
<form method="POST" enctype="multipart/form-data" action="{{ $action }}" class="document-upload" data-document-upload data-document-upload-max-mb="{{ $maxFileMb }}">@csrf
    <input type="hidden" name="{{ $folderField }}" value="{{ $folderId }}">
    <input type="file" name="files[]" multiple hidden @if($accept) accept="{{ $accept }}" @endif data-document-upload-input aria-label="Wybierz pliki do katalogu: {{ $folderName }}">
    <button type="button" class="document-tree-button document-upload-button" data-document-upload-pick title="{{ $uploadTitle ?? 'Wgraj pliki do: '.$folderName.' (do 20 plików, maks. '.$maxFileMb.' MB na plik)' }}" aria-label="{{ $uploadTitle ?? 'Wgraj pliki do katalogu: '.$folderName }}"><i class="ti ti-upload" aria-hidden="true"></i></button>
    <span role="status" class="document-upload-status" data-document-upload-status></span>
</form>
