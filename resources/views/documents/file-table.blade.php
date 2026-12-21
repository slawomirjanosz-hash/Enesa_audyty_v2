<div class="document-files-scroll"><table class="document-files-table" @if($serverSort ?? false) data-server-sort="name,type,size,date,uploader" @endif>
<thead><tr><th>Nazwa pliku</th><th>Typ</th><th>Rozmiar</th><th>Data zapisu</th><th>Dodał</th><th data-sortable="false" style="text-align:right">Akcje</th></tr></thead><tbody>
@foreach($documents as $doc)
<tr><td><a @include('documents.image-attributes', ['imageDocument'=>$doc, 'imagePreviewUrl'=>route('documents.download', [$doc, 'preview'=>'image'])]) @if($doc->isPdf()) data-pdf-preview data-pdf-title="{{ $doc->original_filename }}" @endif href="{{ route('documents.download',$doc) }}">{{ $doc->displayFilename() }}</a></td><td>{{ $doc->isCompanyContract() ? ($doc->contract_kind === 'nda_draft' ? 'Umowa poufności - do podpisu' : 'Wgrana umowa') : match($doc->type){'offer_pdf'=>'Oferta PDF','audit_pdf'=>'Audyt PDF',default=>'Plik'} }}</td><td data-sort-value="{{ $doc->size }}">{{ $doc->formattedSize() }}</td><td data-sort-value="{{ $doc->updated_at->toIso8601String() }}">{{ $doc->updated_at->format('d.m.Y H:i') }}</td><td>{{ $doc->uploader?->name ?? 'System' }}</td><td><div class="document-file-actions">
<a class="document-file-action" href="{{ route('documents.download',$doc) }}" title="Pobierz"><i class="ti ti-download" aria-hidden="true"></i></a>
@if($doc->offer_id)<a class="document-file-action" href="{{route('offers.show',$doc->offer_id)}}" title="Otwórz ofertę"><i class="ti ti-external-link" aria-hidden="true"></i></a>@endif
@can('delete',$doc)<form method="POST" action="{{route('documents.destroy',$doc)}}" onsubmit="return confirm('Usunąć ten dokument?')">@csrf @method('DELETE')<button class="document-file-action danger" title="Usuń dokument"><i class="ti ti-trash" aria-hidden="true"></i></button></form>@endcan
</div></td></tr>
@endforeach
</tbody></table></div>
