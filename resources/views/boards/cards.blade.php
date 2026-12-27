@once
@push('styles')<link rel="stylesheet" href="{{asset('css/board.css')}}"><link rel="stylesheet" href="{{asset('css/board-card-actions.css')}}?v={{filemtime(public_path('css/board-card-actions.css'))}}"><link rel="stylesheet" href="{{asset('css/board-stages.css')}}"><link rel="stylesheet" href="{{asset('css/board-filters.css')}}">@endpush
@push('scripts')<script src="{{asset('js/board.js')}}?v=participants-edit-3" defer></script>@endpush
@endonce
@php
    $archivedBoard = $archivedBoard ?? false;
    $boardAccess = app(\App\Services\BoardAccessService::class);
    $boardPermissions = [];
    $participantOptions = [];
    $leaveTaskRows = ($personalBoard ?? false) ? ($leaveTasks ?? collect()) : collect();
@endphp
@if($archivedBoard)
@include('boards.archive-list')
@else
<div class="task-board" data-board>
    <header class="board-toolbar"><div><h2>{{$archivedBoard ? 'Zarchiwizowane zadania' : 'Zadania'}}</h2><p class="board-muted">Szary: do zrobienia · Pomarańczowy: w trakcie · Zielony: gotowe · Czerwony: po terminie</p></div>@if(($boardManage ?? false) && !$archivedBoard)<button type="button" class="board-primary" data-board-new>+ Dodaj zadanie</button>@endif</header>
    <p data-board-message role="alert" hidden></p>
    <div class="board-columns">
    @foreach(['todo'=>'To Do','in_progress'=>'W trakcie','done'=>'Zrobione'] as $status=>$label)
    <section class="board-column" data-column="{{$status}}" aria-label="{{$label}}"><h3>{{$label}} <span data-count>{{$cards->where('status',$status)->count()+$leaveTaskRows->where('status',$status)->count()}}</span></h3><div data-card-list>
    @foreach($leaveTaskRows->where('status',$status) as $approvalTask)
        @include('boards.leave-approval-tasks')
    @endforeach
    @foreach($cards->where('status',$status) as $card)
    @php
        $owner = $card->project ?? $card->audit;
        $crmTask = $card->relationLoaded('crmTask') ? $card->getRelation('crmTask') : null;
        $calendarEntry = $card->isCalendarEntry();
        $permissionKey = $crmTask ? 'crm' : ($calendarEntry ? 'calendar-'.$card->id : ($card->project_id ? 'p' : 'a').$owner->id);
        $boardPermissions[$permissionKey] ??= [
            'view' => $crmTask || $calendarEntry ? true : $boardAccess->view(auth()->user(), $owner),
            'manage' => $crmTask || $calendarEntry ? false : $boardAccess->manage(auth()->user(), $owner),
        ];
        $permissions = $boardPermissions[$permissionKey];
        $canStatus = $crmTask ? auth()->user()->can('changeStatus',$crmTask) : app(\App\Services\BoardAccessService::class)->changeStatus(auth()->user(),$card);
        $canArchive = app(\App\Services\TaskAccessService::class)->canArchive(auth()->user(),$crmTask ?? $card);
        $canStatus = $canStatus && !$archivedBoard;
        $canEditCard = ($boardManage ?? false) && !$crmTask && app(\App\Services\BoardAccessService::class)->edit(auth()->user(),$card) && !$archivedBoard;
        if($canStatus && app(\App\Services\TaskCompletionService::class)->canManagePeople($crmTask ?? $card,auth()->user())) $participantOptions[$permissionKey] ??= \App\Http\Controllers\BoardCollaborationController::candidates($crmTask ?? $card);
    @endphp
    <article id="{{$crmTask?'crm-task':'board-task'}}-{{$card->id}}" class="board-card board-{{$card->color()}}" data-card="{{$crmTask?'crm-':''}}{{$card->id}}" data-revision="{{$card->revision}}" data-status="{{$card->status}}" draggable="{{$canStatus?'true':'false'}}" data-status-url="{{$crmTask?route('board.crm.status',$crmTask):route('board.status',$card)}}">
        @if($crmTask)<span class="board-owner">CRM · {{$crmTask->company?->name ?? 'Zadanie ogólne'}}@if($crmTask->crmOpportunity) · {{$crmTask->crmOpportunity->title}}@endif</span>
        @elseif($calendarEntry)<span class="board-owner">Kalendarz · {{$card->calendar_kind === 'meeting' ? 'Spotkanie' : 'Zadanie własne'}}</span>
        @elseif($personalBoard ?? false)<a class="board-owner" href="{{route($card->project_id?'projects.show':'audits.show',[$owner,'tab'=>'tasks'])}}">{{$owner->number}} · {{$card->project_id?$owner->name:$owner->title}}</a>@endif
        <h4>{{$card->title}}</h4>
        @if(!$archivedBoard)@include('partials.google-calendar-task', ['googleTask' => $crmTask ?? $card])@endif
        @if($card->description)<p class="board-description">{{$card->description}}</p>@endif
        @unless($crmTask || $calendarEntry)<div class="board-muted">Etap: {{$card->stage?->title ?? 'Bez etapu'}}</div>@endunless
        <div class="board-card-meta"><div>@include('partials.task-confirmations', ['completionTask' => $crmTask ?? $card])</div><div class="board-card-deadline">@if($card->color()==='red')<small class="board-overdue">Po terminie</small>@endif<time datetime="{{$card->due_date?->format('Y-m-d')}}">{{$card->due_date?->format('d.m.Y') ?? 'Bez terminu'}} @if($card->scheduled_time) · {{substr($card->scheduled_time,0,5)}}@endif</time></div></div>
        <div class="board-card-actions">
        @if($canStatus)<select class="board-card-status" data-card-status aria-label="Status zadania: {{$card->title}}" title="{{count(app(\App\Services\TaskCompletionService::class)->people($crmTask ?? $card)) > 1 ? 'Zrobione potwierdza Twój udział' : 'Zmień status zadania'}}">@foreach(['todo'=>'To Do','in_progress'=>'W trakcie','done'=>'Zrobione'] as $value=>$text)<option value="{{$value}}" @selected($card->status===$value)>{{$text}}</option>@endforeach</select>@else<span class="board-muted">{{$label}}</span>@endif
        @unless($calendarEntry || auth()->user()->hasAnyRole(['client_admin','client_user']))<button type="button" class="board-card-icon" data-task-chat data-chat-kind="{{$crmTask?'crm':'board'}}" data-chat-task="{{$card->id}}" title="Zapytaj o zadanie" aria-label="Zapytaj o zadanie"><i class="ti ti-messages" aria-hidden="true"></i></button>@endunless
        @if(!auth()->user()->hasAnyRole(['client_admin','client_user']))<a class="board-card-icon" href="{{route('board.open',['kind'=>$crmTask?'task':'board','id'=>$card->id,'return_to'=>request()->fullUrl()])}}" title="Zobacz zadanie" aria-label="Zobacz zadanie"><i class="ti ti-eye" aria-hidden="true"></i></a>@endif
        @if($canEditCard && !$card->source_stage_id)<button type="button" class="board-card-icon" title="Edytuj zadanie" aria-label="Edytuj zadanie" data-board-edit data-values="{{json_encode($card->only(['id','revision','title','description','stage_task_id','assigned_to','status'])+['due_date'=>$card->due_date?->format('Y-m-d'), 'participants'=>$card->participants->pluck('id')->all(), 'can_manage_participants'=>app(\App\Services\TaskCompletionService::class)->canManagePeople($card,auth()->user())])}}" data-update-url="{{route('board.update',$card)}}"><i class="ti ti-pencil" aria-hidden="true"></i></button>@endif
        @if($canArchive)<button type="button" class="board-card-icon" data-board-archive data-restore="0" data-archive-url="{{route('board.archive',[$crmTask ? 'crm' : 'board',$card->id])}}" title="Archiwizuj zadanie" aria-label="Archiwizuj zadanie"><i class="ti ti-archive" aria-hidden="true"></i></button>@endif
        @if(app(\App\Services\TaskAccessService::class)->canDelete(auth()->user(),$crmTask ?? $card))<button type="button" class="board-card-icon board-card-icon-danger" data-board-delete data-delete-url="{{route('board.permanent-delete',[$crmTask?'crm':'board',$card->id])}}" title="Usuń zadanie trwale" aria-label="Usuń zadanie trwale"><i class="ti ti-trash" aria-hidden="true"></i></button>@endif
        </div>
        @if($canStatus && !$calendarEntry && app(\App\Services\TaskCompletionService::class)->canManagePeople($crmTask ?? $card, auth()->user()))<details class="board-people"><summary>Osoby przy zadaniu</summary><form data-participants action="{{route('board.participants',[$crmTask?'crm':'board',$card->id])}}"><p class="board-muted">Osoba odpowiedzialna: {{$card->assignee?->name ?? 'Nieprzypisane'}}. Wybierz dodatkowych współwykonawców.</p>
        @foreach($participantOptions[$permissionKey] as $person)@if($person->id!==$card->assigned_to)<label><input type="checkbox" name="participants[]" value="{{$person->id}}" @checked($card->participants->contains('id',$person->id))> {{$person->name}}</label>@endif @endforeach
        <button type="submit">Zapisz osoby</button></form></details>@endif
    </article>
    @endforeach
    </div></section>
    @endforeach
    </div>
</div>

@endif
