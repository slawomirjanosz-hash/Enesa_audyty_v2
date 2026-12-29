@if(auth()->user()?->hasAnyRole(['client_admin','client_user']) === false)
<th data-sortable="false" class="document-select-column"><input type="checkbox" data-document-select-all aria-label="Zaznacz wszystkie widoczne pliki w tej tabeli" title="Zaznacz wszystkie widoczne pliki w tej tabeli"></th>
@endif
