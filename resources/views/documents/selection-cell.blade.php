@if(auth()->user()?->hasAnyRole(['client_admin','client_user']) === false)
<td class="document-select-column"><input type="checkbox" data-document-select value="{{ $selectionDocument->id }}" aria-label="Zaznacz plik: {{ $selectionDocument->displayFilename() }}"></td>
@endif
