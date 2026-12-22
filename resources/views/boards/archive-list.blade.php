@php
    $archivePageParameter = isset($boardOwner) ? 'board_page' : (request('tab') === 'trash' ? 'archive_page' : 'page');
@endphp
<style>.task-archive-table th,.task-archive-table td{padding:12px;border-bottom:1px solid #e5e1d8;text-align:left;font-size:13px;vertical-align:top}.task-archive-table th{background:#fafaf6;font-size:12px;color:#52625b}.task-archive-table summary{cursor:pointer;font-size:12px;margin:6px 0}</style>
<div class="task-board" data-board>
    <h2 style="font-size:20px;margin:16px 0">Zarchiwizowane zadania</h2>
    <p data-board-message role="alert" hidden></p>
    <div style="overflow-x:auto;background:#fff;border:1px solid #dbe3df;border-radius:10px">
        <table class="crm-table task-archive-table" style="width:100%;border-collapse:collapse" data-server-sort="title,status,due_date,deleted_at," data-sort-prefix="archive" data-page-parameter="{{$archivePageParameter}}" aria-label="Archiwum zadań">
            <thead><tr><th>Zadanie</th><th>Status</th><th>Termin</th><th>Zarchiwizowano</th><th data-sortable="false">Akcje</th></tr></thead>
            <tbody>
            @forelse($cards as $card)
                @php
                    $task = $card->relationLoaded('crmTask') ? $card->getRelation('crmTask') : $card;
                    $isCrm = $task instanceof \App\Models\Task;
                    $owner = $card->project ?? $card->audit;
                    $canRestore = app(\App\Services\TaskCompletionService::class)->canEditContent($task,auth()->user()) && ($isCrm ? auth()->user()->can('update',$task) : app(\App\Services\BoardAccessService::class)->changeStatus(auth()->user(),$card));
                @endphp
                <tr data-card="{{$isCrm?'crm-':''}}{{$card->id}}" data-revision="{{$card->revision}}">
                    <td data-sort-value="{{$card->title}}" style="padding:12px">
                        <strong>{{$card->title}}</strong>
                        <div class="board-muted">{{$isCrm ? 'CRM · '.($task->company?->name ?? 'Zadanie ogólne') : ($owner ? $owner->number.' · '.($owner->name ?? $owner->title) : 'Kalendarz')}}</div>
                        @if($card->description)<details><summary>Opis zadania</summary><p style="white-space:pre-wrap;line-height:1.6">{{$card->description}}</p></details>@endif
                        @include('partials.task-confirmations',['completionTask'=>$task])
                    </td>
                    <td data-sort-value="{{$card->status}}" style="padding:12px">{{['todo'=>'To Do','in_progress'=>'W trakcie','done'=>'Zrobione'][$card->status] ?? $card->status}}</td>
                    <td data-sort-value="{{$card->due_date?->format('Y-m-d')}}" style="padding:12px">{{$card->due_date?->format('d.m.Y') ?? '—'}}</td>
                    <td data-sort-value="{{$card->deleted_at?->timestamp}}" style="padding:12px">{{$card->deleted_at?->format('d.m.Y H:i') ?? '—'}}</td>
                    <td style="padding:12px">
                        @if($canRestore)<button type="button" data-board-archive data-restore="1" data-archive-url="{{route('board.archive',[$isCrm?'crm':'board',$card->id])}}" title="Przywróć zadanie"><i class="ti ti-restore" aria-hidden="true"></i> Przywróć</button>@endif
                        @if(\App\Http\Controllers\TaskDeletionController::administrator(auth()->user()))<button type="button" data-board-delete data-delete-url="{{route('board.permanent-delete',[$isCrm?'crm':'board',$card->id])}}" title="Usuń zadanie trwale" aria-label="Usuń zadanie trwale"><i class="ti ti-trash" aria-hidden="true"></i></button>@endif
                    </td>
                </tr>
            @empty<tr><td colspan="5" style="padding:20px">Brak zarchiwizowanych zadań.</td></tr>@endforelse
            </tbody>
        </table>
    </div>
    @if(($leaveTasks ?? collect())->isNotEmpty())
        <h2 style="font-size:18px;margin:20px 0 12px">Zarchiwizowane decyzje urlopowe</h2>
        <table style="width:100%"><thead><tr><th>Osoba</th><th>Od</th><th>Do</th><th>Status</th><th data-sortable="false">Akcje</th></tr></thead><tbody>
        @foreach($leaveTasks as $approvalTask)<tr data-leave-task="{{$approvalTask->id}}"><td>{{$approvalTask->leave->user?->name}}</td><td data-sort-value="{{$approvalTask->leave->start_date->format('Y-m-d')}}">{{$approvalTask->leave->start_date->format('d.m.Y')}}</td><td data-sort-value="{{$approvalTask->leave->end_date->format('Y-m-d')}}">{{$approvalTask->leave->end_date->format('d.m.Y')}}</td><td>{{\App\Models\HrLeave::APPROVAL_STATUSES[$approvalTask->leave->approval_status]}}</td><td><a href="{{route('hr.index',['tab'=>'leaves','leave_scope'=>'team'])}}#leave-{{$approvalTask->hr_leave_id}}">Zobacz decyzję</a></td></tr>@endforeach
        </tbody></table>
    @endif
</div>
