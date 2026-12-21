@php
    $sharingService = app(\App\Services\WorkspaceDocumentSharing::class);
    $canShareResource = $sharingService->canShare(auth()->user(), $sharingResource) && !session()->has('support_user_preview');
@endphp
@if($canShareResource)
@include('documents.tree-assets')
@php
    $sharingIsProject = $sharingWorkspace instanceof \App\Models\Project;
    $sharingKind = $sharingIsProject ? 'project' : 'audit';
    $sharingType = $sharingResource instanceof \App\Models\Document ? 'document' : 'folder';
    $sharingId = 'share-users-'.$sharingKind.'-'.$sharingType.'-'.$sharingResource->id;
    $sharingGrants = $sharingResource->userGrants()->with('user')->get();
    $sharingSelected = old('_document_user_share') === $sharingId ? (array)old('user_ids', []) : $sharingGrants->pluck('user_id')->all();
    $sharingPeople = ($documentShareCandidates ?? collect())->merge($sharingGrants->pluck('user')->filter())->unique('id')->sortBy('name');
@endphp
<button type="button" class="document-tree-button" data-document-create-open="{{$sharingId}}" title="Udostępnij użytkownikom" aria-label="Udostępnij użytkownikom: {{$sharingResource->original_filename ?? $sharingResource->name}}"><i class="ti ti-users" aria-hidden="true"></i> Użytkownicy</button>
<dialog id="{{$sharingId}}" class="document-create-dialog document-user-share-dialog" aria-labelledby="{{$sharingId}}-title" @if(old('_document_user_share') === $sharingId && $errors->any()) data-document-create-reopen @endif>
    <div class="document-create-heading"><h2 id="{{$sharingId}}-title">Udostępnij użytkownikom</h2><button type="button" class="document-tree-button" data-document-create-close aria-label="Zamknij">×</button></div>
    <p class="document-share-help"><strong>{{$sharingResource->original_filename ?? $sharingResource->name}}</strong><br>{{$sharingType === 'folder' ? 'Odczyt i pobieranie plików z tego katalogu i jego podkatalogów, także plików dodanych później.' : 'Odczyt i pobieranie tego pliku.'}}</p>
    <p class="document-share-help">Osoby ze standardowym dostępem widzą dokumenty bez dodatkowego udostępnienia. Odznaczenie usuwa udostępnienie nadane w tym miejscu; dostęp może też wynikać z katalogu nadrzędnego.</p>
    <label for="{{$sharingId}}-search">Szukaj użytkownika</label><input id="{{$sharingId}}-search" type="search" data-document-share-search autocomplete="off" placeholder="Imię lub nazwisko">
    <form method="POST" action="{{route('workspace-document-sharing.update',[$sharingKind,$sharingWorkspace->id,$sharingType,$sharingResource->id])}}">@csrf @method('PUT')
        <input type="hidden" name="_document_user_share" value="{{$sharingId}}"><input type="hidden" name="share_version" value="{{$sharingService->version($sharingResource)}}">
        <div class="document-share-people">
        @forelse($sharingPeople as $person)
            @php
                $alreadySelected = in_array($person->id, $sharingSelected);
                $eligibleRecipient = $sharingService->ownerVisible($person, $sharingWorkspace) && !$person->trashed();
                $automatic = $eligibleRecipient && $sharingService->normalAccess($person, $sharingWorkspace);
            @endphp
            @if($person->id !== auth()->id() || $alreadySelected)
            @if($automatic && $alreadySelected)<input type="hidden" name="user_ids[]" value="{{$person->id}}">@endif
            <label class="document-share-person" data-document-share-person><input type="checkbox" name="user_ids[]" value="{{$person->id}}" @checked($automatic || $alreadySelected) @disabled($automatic || (!$eligibleRecipient && !$alreadySelected))><span>{{$person->name}}<small>{{$automatic ? 'Standardowy dostęp — nie wymaga udostępnienia' : ($eligibleRecipient ? 'Dostęp do odczytu po udostępnieniu' : 'Konto nieaktywne lub brak dostępu do projektu / audytu')}}</small></span></label>
            @endif
        @empty<p class="document-share-help">Brak użytkowników mających dostęp do tego projektu lub audytu.</p>@endforelse
        </div>
        @if(old('_document_user_share') === $sharingId)@foreach($errors->all() as $error)<p role="alert" class="document-upload-error">{{$error}}</p>@endforeach @endif
        <div class="document-create-actions"><button type="button" class="document-tree-button" data-document-create-close>Anuluj</button><button class="document-tree-button document-tree-primary">Zapisz udostępnienia</button></div>
    </form>
</dialog>
@endif
