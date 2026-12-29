<div style="overflow:auto"><table class="aw-table"><thead><tr>@include('documents.selection-heading')<th>Plik</th><th>Rozmiar</th><th>Dodał</th><th>Data</th><th data-sortable="false">Akcje</th></tr></thead><tbody>
@forelse($documents as $document)
<tr @if($canManage) @include('documents.move-attributes', ['moveWorkspace'=>$audit, 'moveKind'=>'audits']) @endif>@include('documents.selection-cell', ['selectionDocument'=>$document])<td><a draggable="false" @include('documents.image-attributes', ['imageDocument'=>$document, 'imagePreviewUrl'=>route(($clientView?'client.':'').'audits.documents.download', [$audit,$document,'preview'=>'image'])]) @if($document->isPdf()) data-pdf-preview data-pdf-title="{{ $document->original_filename }}" @endif href="{{route(($clientView?'client.':'').'audits.documents.download',[$audit,$document])}}">{{$document->original_filename}}</a></td>
<td data-sort-value="{{$document->size}}">{{$document->formattedSize()}}</td><td>{{$document->uploader?->name??'System'}}</td><td data-sort-value="{{$document->created_at->toIso8601String()}}">{{$document->created_at->format('d.m.Y H:i')}}</td>
<td>@if($canManage)
<form method="POST" action="{{route('audits.documents.move',[$audit,$document])}}">@csrf @method('PATCH')
<select name="audit_document_folder_id" aria-label="Folder dla {{$document->original_filename}}"><option value="">Folder główny</option>@foreach($audit->documentFolders as $destination)<option value="{{$destination->id}}" @selected($document->audit_document_folder_id===$destination->id)>{{collect(\App\Support\DocumentTree::ancestorIds($audit->documentFolders,$destination->id))->reverse()->map(fn($id) => $audit->documentFolders->firstWhere('id',$id)->name)->implode(' / ')}}</option>@endforeach</select><button class="aw-btn soft">Przenieś</button>
</form>
<form method="POST" action="{{route('audits.documents.destroy',[$audit,$document])}}" onsubmit="return confirm('Usunąć plik?')">@csrf @method('DELETE')<button class="aw-btn red">Usuń</button></form>
@endif
@unless($clientView)@include('documents.user-sharing',['sharingResource'=>$document,'sharingWorkspace'=>$audit])@endunless
</td></tr>
@empty<tr><td colspan="{{ auth()->user()?->hasAnyRole(['client_admin','client_user']) === false ? 6 : 5 }}">Brak dokumentów.</td></tr>@endforelse
</tbody></table></div>
