<div id="modal-task" data-task-modal role="dialog" aria-modal="true" aria-label="Nowe zadanie" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9000;align-items:center;justify-content:center;">
    <div style="background:#fff;border-radius:14px;padding:28px;width:100%;max-width:500px;box-shadow:0 20px 60px rgba(0,0,0,.25);">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;">
            <div style="font-family:'Manrope',sans-serif;font-size:16px;font-weight:700;"><i class="ti ti-checklist" style="color:var(--green);margin-right:8px;"></i>Nowe zadanie</div>
            <button onclick="document.getElementById('modal-task').style.display='none'" style="background:none;border:none;cursor:pointer;font-size:20px;color:#888;">×</button>
        </div>
        <form method="POST" action="{{ route('crm.tasks.store') }}" data-crm-task-create>
            @csrf
            @if($taskCreateReturnToBoard ?? false)<input type="hidden" name="return_to_board" value="1">@endif
            @foreach($errors->taskCreate->all() as $error)<p role="alert">{{ $error }}</p>@endforeach
            <div style="margin-bottom:12px;">
                <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Tytuł *</label>
                <input type="text" name="title" value="{{ old('title') }}" required style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;box-sizing:border-box;">
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
                <div>
                    <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Przypisany</label>
                    <select name="assigned_to" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;">
                        <option value="">— brak —</option>
                        @foreach($users as $u) @continue($u->hasRole('superadmin'))
                        <option value="{{ $u->id }}" @selected((string)old('assigned_to',auth()->id()) === (string)$u->id)>{{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Firma</label>
                    <select name="company_id" id="task-company" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;">
                        <option value="">— brak —</option>
                        @foreach($companies as $c)
                        <option value="{{ $c->id }}" @selected((string)old('company_id') === (string)$c->id)>{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div style="margin-bottom:12px;">
                <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Szansa CRM</label>
                <select name="crm_opportunity_id" id="task-opportunity" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;">
                    <option value="">— bez powiązania —</option>
                    @foreach($taskOpportunities as $opportunity)
                        <option value="{{ $opportunity->id }}" data-company-id="{{ $opportunity->company_id }}" @selected((string)old('crm_opportunity_id') === (string)$opportunity->id)>{{ $opportunity->title }}{{ $opportunity->company ? ' — '.$opportunity->company->name : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;margin-bottom:12px;">
                <div>
                    <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Termin</label>
                    <input type="date" name="due_date" value="{{ old('due_date') }}" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;box-sizing:border-box;">
                </div>
                <div>
                    <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Priorytet</label>
                    <select name="priority" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;">
                        <option value="medium" @selected(old('priority','medium') === 'medium')>Średni</option>
                        <option value="high" @selected(old('priority','medium') === 'high')>Wysoki</option>
                        <option value="low" @selected(old('priority','medium') === 'low')>Niski</option>
                    </select>
                </div>
                <div>
                    <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Status</label>
                    <select name="status" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;">
                        <option value="todo" @selected(old('status','todo') === 'todo')>To Do</option>
                        <option value="in_progress" @selected(old('status','todo') === 'in_progress')>W toku</option>
                        <option value="done" @selected(old('status','todo') === 'done')>Zrobione</option>
                    </select>
                </div>
            </div>
            <label style="display:block;margin-bottom:12px;">Godzina (opcjonalnie)<input type="time" name="scheduled_time" value="{{ old('scheduled_time') }}" style="display:block;width:100%;padding:8px;border:1px solid #D0CCC0;border-radius:7px;"></label>
            @include('partials.task-participant-picker')
            <div style="margin-bottom:16px;">
                <label style="display:block;font-size:11px;font-weight:700;color:#555;margin-bottom:4px;font-family:'Manrope',sans-serif;">Opis</label>
                <textarea name="description" rows="2" style="width:100%;background:#FAFAF6;border:1px solid #D0CCC0;border-radius:7px;padding:8px 10px;font-size:13px;font-family:'Lato',sans-serif;outline:none;resize:none;box-sizing:border-box;">{{ old('description') }}</textarea>
            </div>
            @include('partials.task-status-notification')
            @include('partials.google-calendar-assignment')
            <div style="display:flex;gap:10px;justify-content:flex-end;">
                <button type="button" onclick="document.getElementById('modal-task').style.display='none'" class="btn-secondary">Anuluj</button>
                <button type="submit" class="btn-primary"><i class="ti ti-plus"></i> Dodaj zadanie</button>
            </div>
        </form>
    </div>
</div>


@once @push('scripts')<script src="{{ asset('js/crm-task-create.js') }}" defer></script>@endpush @endonce
@once
@push('styles')
<style>
[data-crm-task-create] .btn-primary{display:inline-flex;align-items:center;gap:6px;background:var(--green);color:#F5F0E8;border:0;border-radius:8px;padding:8px 16px;font-family:'Manrope',sans-serif;font-size:13px;font-weight:700;cursor:pointer;text-decoration:none}
[data-crm-task-create] .btn-primary:hover{background:#143d2d}
[data-crm-task-create] .btn-secondary{display:inline-flex;align-items:center;gap:6px;background:#fff;color:#333;border:1px solid #D0CCC0;border-radius:8px;padding:7px 14px;font-family:'Manrope',sans-serif;font-size:13px;font-weight:600;cursor:pointer}
[data-crm-task-create] .btn-secondary:hover{background:#F4F1EA}
</style>
@endpush
@endonce
