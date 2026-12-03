@props(['action', 'dialogId', 'parentId' => null])
@include('documents.tree-assets')
<button type="button" class="document-tree-button" data-document-create-open="{{ $dialogId }}"><i class="ti ti-folder-plus" aria-hidden="true"></i> Nowy katalog</button>
<dialog id="{{ $dialogId }}" class="document-create-dialog" aria-labelledby="{{ $dialogId }}-title" @if(old('_document_create_folder') === $dialogId && $errors->has('name')) data-document-create-reopen @endif>
    <div class="document-create-heading"><h2 id="{{ $dialogId }}-title">Nowy katalog</h2><button type="button" class="document-tree-button" data-document-create-close aria-label="Zamknij">×</button></div>
    <form method="POST" action="{{ $action }}">@csrf
        <input type="hidden" name="_document_create_folder" value="{{ $dialogId }}">
        <input type="hidden" name="parent_id" value="{{ $parentId }}">
        <label for="{{ $dialogId }}-name">Nazwa katalogu</label>
        <input id="{{ $dialogId }}-name" name="name" maxlength="120" required autofocus value="{{ old('_document_create_folder') === $dialogId ? old('name') : '' }}" autocomplete="off">
        @if(old('_document_create_folder') === $dialogId)@error('name')<p role="alert" class="document-upload-error">{{ $message }}</p>@enderror @endif
        <div class="document-create-actions"><button type="button" class="document-tree-button" data-document-create-close>Anuluj</button><button class="document-tree-button document-tree-primary">Utwórz katalog</button></div>
    </form>
</dialog>
