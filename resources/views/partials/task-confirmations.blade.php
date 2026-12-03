@php
    $confirmationPeople = $completionTask->participants;
    $responsible = $completionTask instanceof \App\Models\BoardTask ? $completionTask->assignee : $completionTask->assignedUser;
    $confirmationPeople = collect([$responsible])->filter()->merge($confirmationPeople)->unique('id');
    $confirmations = $completionTask->completion_confirmations ?? [];
    $confirmationActor = auth()->user();
    $confirmationEditable = !$completionTask->trashed() && $confirmationActor && (
        $completionTask instanceof \App\Models\BoardTask
            ? app(\App\Services\BoardAccessService::class)->changeStatus($confirmationActor, $completionTask)
            : $confirmationActor->can('update', $completionTask)
    );
    $confirmationUrl = $completionTask instanceof \App\Models\BoardTask
        ? route('board.status', $completionTask)
        : route('board.crm.status', $completionTask);
    $confirmationRevision = $completionTask instanceof \App\Models\BoardTask ? $completionTask->revision : $completionTask->board_revision;
@endphp
<span style="display:flex;flex-direction:column;gap:6px;font-size:12px;margin-bottom:6px;" data-task-confirmations>
@forelse($confirmationPeople as $person)
    @php
        $personDone = isset($confirmations[$person->id]) || ($confirmationPeople->count() === 1 && $completionTask->status === 'done');
        $personStatus = $personDone ? 'Zrobione' : ($completionTask->status === 'todo' ? 'Do zrobienia' : 'W trakcie');
    @endphp
    <span style="display:flex;align-items:baseline;gap:7px;" data-task-person="{{ $person->id }}" data-completion="{{ $personDone ? 'done' : 'pending' }}">
        @if($confirmationPeople->count() > 1)
            <input type="checkbox" data-task-confirm-toggle data-url="{{ $confirmationUrl }}" data-person="{{ $person->id }}" data-revision="{{ $confirmationRevision ?? 1 }}" @checked($personDone) @disabled(!$confirmationEditable || ($person->id !== $confirmationActor?->id && !app(\App\Services\TaskCompletionService::class)->canManagePeople($completionTask, $confirmationActor))) aria-label="Potwierdzenie wykonania: {{ $person->name }}" style="width:auto;margin:0">
        @endif
        <span aria-hidden="true" style="display:inline-block;width:10px;height:10px;flex:0 0 10px;border-radius:50%;background:{{ $personDone ? '#15803d' : '#d97706' }};"></span>
        <span>{{ $person->name }} <small style="color:{{ $personDone ? '#15803d' : '#92400e' }};">— {{ $personStatus }}</small></span>
    </span>
@empty<span>Nieprzypisane</span>@endforelse
</span>
<small style="display:block;color:#7a8a80;font-size:11px;">Wyznaczył(a): {{ $completionTask->createdBy?->name ?? 'Brak informacji' }}</small>

@once @push('scripts')<script src="{{ asset('js/task-confirmations.js') }}" defer></script>@endpush @endonce
