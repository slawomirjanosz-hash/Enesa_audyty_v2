@once
@push('styles')<style>[data-supervisor-row][hidden]{display:none!important}</style>@endpush
@endonce
@php
    $supervisorChoices = $allUsers->filter(fn($candidate) => $candidate->is_active && !$candidate->hasAnyRole(['client_admin','client_user']) && ($candidate->hasRole('superadmin') || $candidate->canAny(['hr.leaves.view','system.full_access'])));
    $chosenSupervisors = array_map('intval', (array) old('supervisor_ids', old('supervisor_id') ? [old('supervisor_id')] : []));
@endphp
<div class="mf-group" data-supervisor-picker="{{$prefix}}">
<input type="hidden" name="supervisors_present" value="1">
<label class="mf-label">Przełożeni — informacja o złożeniu wniosku</label>
<div style="border:1px solid #d5dcd7;border-radius:7px;padding:8px;max-height:180px;overflow:auto">
@foreach($supervisorChoices as $candidate)
<label style="display:flex;align-items:center;gap:9px;padding:6px;font-size:13px;cursor:pointer" data-supervisor-row="{{$candidate->id}}"><input type="checkbox" name="supervisor_ids[]" value="{{$candidate->id}}" @checked(in_array($candidate->id,$chosenSupervisors,true))> {{$candidate->name}}</label>
@endforeach
</div>
<label class="mf-label" for="{{$prefix}}_supervisor_id" style="margin-top:12px">Osoba zatwierdzająca urlopy</label>
<select id="{{$prefix}}_supervisor_id" name="supervisor_id" class="mf-select mf-input" data-supervisor-approver>
<option value="">Nie wskazano</option>
@foreach($supervisorChoices as $candidate)<option value="{{$candidate->id}}" @selected((string)old('supervisor_id')===(string)$candidate->id)>{{$candidate->name}}</option>@endforeach
</select>
<small>Wszyscy zaznaczeni dostaną informację o złożeniu wniosku. Tylko wybrana osoba zatwierdza, dostaje zadanie i przypomnienia. Pozostali widzą status w systemie. Wysłane wnioski zachowują zapisanych odbiorców i osobę zatwierdzającą. Ponowne wysłanie korzysta z aktualnych ustawień.</small>
</div>
