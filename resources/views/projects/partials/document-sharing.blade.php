<x-document-sharing :sharing-key="'project-'.$project->id.'-folder-'.$folder->id">
    <form method="POST" action="{{route('projects.document-folders.shares.store',[$project,$folder])}}" class="document-share-form">@csrf
        <div class="field"><label for="share-new-access-{{$folder->id}}">Uprawnienia linku</label><select id="share-new-access-{{$folder->id}}" name="access_level" title="Odczyt i edycja pozwala klientowi wgrywać pliki do tego katalogu.">@foreach(\App\Models\ProjectDocumentShare::ACCESS_LEVELS as $value=>$label)<option value="{{$value}}">{{$label}}</option>@endforeach</select></div>
        <div class="field"><label>Ważny do (opcjonalnie)</label><input type="datetime-local" name="expires_at" min="{{now()->addMinute()->format('Y-m-d\TH:i')}}"></div>
        <button class="btn btn-soft"><i class="ti ti-link"></i> Utwórz link</button>
    </form>
    @if($folder->shares->isNotEmpty())
    <div class="document-share-links">
        @foreach($folder->shares as $share)
        @php($shareUrl = URL::signedRoute('public.project-documents.show', $share))
        <div style="display:flex;align-items:center;gap:7px;margin-top:9px;flex-wrap:wrap;opacity:{{$share->isAvailable()?1:.55}}">
            <input class="document-share-url" id="share-url-{{$share->id}}" value="{{$shareUrl}}" readonly aria-label="Link do katalogu {{$folder->name}}" style="flex:1 1 260px;min-width:0;width:260px;border:1px solid #d8d3c8;border-radius:6px;padding:7px">
            @if($share->isAvailable())
            <form method="POST" action="{{route('projects.document-folders.shares.update',[$project,$folder,$share])}}" class="document-share-access-form">@csrf @method('PATCH')
                <select name="access_level" aria-label="Uprawnienia linku {{$share->id}} do katalogu {{$folder->name}}" title="Odczyt i edycja pozwala klientowi wgrywać pliki do tego katalogu.">@foreach(\App\Models\ProjectDocumentShare::ACCESS_LEVELS as $value=>$label)<option value="{{$value}}" @selected($share->access_level===$value)>{{$label}}</option>@endforeach</select>
                <button class="btn btn-soft">Zapisz uprawnienia</button>
            </form>
            @else<span class="badge">{{$share->accessLabel()}}</span>@endif
            @if($share->expires_at)<small>do {{$share->expires_at->format('d.m.Y H:i')}}</small>@endif
            @if($share->isAvailable())<button type="button" class="btn btn-soft" onclick="copyShareLink('share-url-{{$share->id}}',this)">Kopiuj</button><form method="POST" action="{{route('projects.document-folders.shares.revoke',[$project,$folder,$share])}}">@csrf @method('PATCH')<button class="btn btn-red">Wyłącz</button></form>@else<span class="badge badge-red">Nieaktywny</span>@endif
        </div>
        @endforeach
    </div>
    @else<p class="document-folder-empty">Nie utworzono jeszcze linku do tego katalogu.</p>@endif
</x-document-sharing>
