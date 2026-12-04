@if($canManageCrm || auth()->user()->can('crm.leads.manage'))
<section id="opportunity-action-editor" class="crm-action-editor" hidden>
    <form id="opportunity-action-form" method="POST" data-action-template="{{route('crm.opportunities.activities.store',['opportunity'=>'__opportunity__'])}}" data-current-user="{{auth()->id()}}" data-today="{{now()->timezone('Europe/Warsaw')->toDateString()}}">
        @csrf
        <h3>Dodaj działanie</h3>
        <p data-lead-action-error role="alert" hidden></p>
        <label>Co — opis<textarea name="action_description" rows="3" maxlength="10000" required></textarea></label>
        <div class="crm-action-fields">
            <label>Kiedy — data działania<input type="date" name="action_due_date" required></label>
            <label>Kto wykonał<select name="action_assigned_to" required>@foreach($users as $person)<option value="{{$person->id}}">{{$person->name}}</option>@endforeach</select></label>
        </div>
        <div class="crm-action-buttons"><button type="button" class="btn-secondary" data-lead-action-cancel>Anuluj</button><button type="submit" class="btn-primary">Dodaj działanie</button></div>
    </form>
</section>
<p id="opportunity-action-status" role="status" class="crm-action-status"></p>
@endif
