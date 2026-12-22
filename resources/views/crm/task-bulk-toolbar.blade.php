<form id="crm-task-bulk" method="POST" action="{{ route('crm.tasks.bulk-actions') }}" class="crm-task-bulk-toolbar" data-task-bulk>
    @csrf
    <input type="hidden" name="confirm" value="1">
    <span data-task-bulk-count aria-live="polite">Zaznaczono 0</span>
    <label>Działanie
        <select name="action" required>
            <option value="archive">Przenieś do archiwum</option>
            @if($tasks->concat($myTasks)->contains(fn($task)=>app(\App\Services\TaskAccessService::class)->canDelete(auth()->user(),$task)))<option value="delete">Usuń trwale</option>@endif
        </select>
    </label>
    <button type="submit" class="btn-secondary" disabled data-task-bulk-submit>Wykonaj</button>
    <button type="button" class="btn-secondary" data-task-bulk-clear>Odznacz wszystkie</button>
    <span data-task-bulk-payload></span>
</form>
@foreach($errors->bulkTasks->all() as $error)<p role="alert" style="color:#b91c1c">{{ $error }}</p>@endforeach
@once
@push('scripts')<script src="{{ asset('js/crm-task-bulk.js') }}" defer></script>@endpush
<style>.crm-task-bulk-toolbar{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin:12px 0;font:inherit;font-size:13px}.crm-task-bulk-toolbar label{display:flex;align-items:center;gap:6px}.crm-task-bulk-toolbar select{font:inherit;padding:7px;border:1px solid #D0CCC0;border-radius:7px;background:#fff}.crm-task-bulk-toolbar button:disabled{opacity:.5;cursor:default}.crm-table th.task-selection,.crm-table td.task-selection{width:32px;text-align:center;padding-inline:8px}.task-selection input{width:auto;margin:0}</style>
@endonce
