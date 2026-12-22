@foreach($fields as $field)
@php($value = old('values.'.$field['name'], $payload[$field['name']] ?? null))
<div class="de-field">
<label for="field-{{ $field['name'] }}">{{ $field['label'] }} @if($field['required'])<span class="de-required">wymagane</span>@endif</label>
@if($field['type'] === 'table')
<div class="de-table-editor" data-table-field="{{ $field['name'] }}">
<div class="de-scroll"><table data-sortable="false"><thead><tr>@foreach($field['columns'] as $column)<th scope="col">{{ ucfirst(str_replace('_',' ',$column)) }}</th>@endforeach<th scope="col">Wiersz</th></tr></thead><tbody>
@foreach(($value ?: [array_fill_keys($field['columns'], '')]) as $index => $row)
<tr>@foreach($field['columns'] as $column)<td><textarea aria-label="{{ $field['label'] }} — {{ $column }}" name="values[{{ $field['name'] }}][{{ $index }}][{{ $column }}]" rows="2">{{ $row[$column] ?? '' }}</textarea></td>@endforeach<td><button type="button" class="de-btn" data-remove-row>Usuń</button></td></tr>
@endforeach
</tbody></table></div><button type="button" class="de-btn" data-add-row>Dodaj wiersz</button>
</div>
@elseif($field['type'] === 'text')
<textarea id="field-{{ $field['name'] }}" name="values[{{ $field['name'] }}]" rows="2">{{ $value }}</textarea>
@else
<textarea id="field-{{ $field['name'] }}" name="values[{{ $field['name'] }}]" rows="{{ $field['name'] === 'body' ? 14 : ($field['type'] === 'section' ? 2 : 4) }}">{{ is_array($value) ? implode("\n\n", $value) : $value }}</textarea>
<small>{{ $field['type'] === 'section' ? 'Puste pole pomija tę sekcję dokumentu.' : 'Oddziel kolejne akapity lub pozycje pustą linią.' }}</small>
@endif
</div>
@endforeach
<script src="{{ asset('js/document-engine.js') }}" defer></script>
