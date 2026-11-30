<x-document-sharing :sharing-key="'project-'.$project->id.'-folder-'.$folder->id">
    <form method="POST" action="{{route('projects.document-folders.shares.store',[$project,$folder])}}" class="document-share-form">@csrf
        <div class="field"><label>Uprawnienia linku</label><select name="access_level"><option value="view">Tylko przeglądanie</option><option value="upload">Przeglądanie i dodawanie plików</option></select></div>
        <div class="field"><label>Ważny do (opcjonalnie)</label><input type="datetime-local" name="expires_at" min="{{now()->addMinute()->format('Y-m-d\TH:i')}}"></div>
        <button class="btn btn-soft"><i class="ti ti-link"></i> Utwórz link</button>
    </form>
    @if($folder->shares->isNotEmpty())
    <div class="document-share-links">
        @foreach($folder->shares as $share)
        @php($shareUrl = URL::signedRoute('public.project-documents.show', $share))
        <div style="display:flex;align-items:center;gap:7px;margin-top:9px;flex-wrap:wrap;opacity:{{$share->isAvailable()?1:.55}}">
            <input class="document-share-url" id="share-url-{{$share->id}}" value="{{$shareUrl}}" readonly aria-label="Link do katalogu {{$folder->name}}" style="flex:1;min-width:0;width:260px;border:1px solid #d8d3c8;border-radius:6px;padding:7px">
            <span class="badge">{{$share->allowsUpload()?'Może dodawać':'Tylko podgląd'}}</span>
            @if($share->expires_at)<small>do {{$share->expires_at->format('d.m.Y H:i')}}</small>@endif
            @if($share->isAvailable())<button type="button" class="btn btn-soft" onclick="copyShareLink('share-url-{{$share->id}}',this)">Kopiuj</button><form method="POST" action="{{route('projects.document-folders.shares.revoke',[$project,$folder,$share])}}">@csrf @method('PATCH')<button class="btn btn-red">Wyłącz</button></form>@else<span class="badge badge-red">Nieaktywny</span>@endif
        </div>
        @endforeach
    </div>
    @else<p class="document-folder-empty">Nie utworzono jeszcze linku do tego katalogu.</p>@endif
</x-document-sharing>
