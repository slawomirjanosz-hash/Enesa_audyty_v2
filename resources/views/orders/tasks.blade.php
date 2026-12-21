<section id="tasks" class="o-card case-tasks" aria-labelledby="case-tasks-title">
    <div class="case-section-heading"><div><p class="case-eyebrow">PLAN PRACY</p><h2 id="case-tasks-title">Zadania do wykonania <span class="case-count">{{ $order->tasks->count() }}</span></h2><p class="case-section-description">Zatwierdź zakres, przygotuj projekt i zaznacz postęp pracy.</p></div>@if($canManage && !$closed)<a class="o-btn" href="#new-task"><i class="ti ti-plus" aria-hidden="true"></i>Dodaj zadanie</a>@endif</div>
    <div class="case-task-list">
    @forelse($order->tasks->sortBy(fn($t) => array_search($t->status, ['proposed','in_progress','todo','waiting','completed','cancelled'])) as $task)
        @php
            $canPrepare = $canManage || ($task->assigned_to === auth()->id() && $task->status !== 'proposed');
            $taskClosed = in_array($task->status, ['completed', 'cancelled']);
            $stateTone = $task->status === 'proposed' ? 'amber' : ($task->status === 'in_progress' ? 'teal' : 'neutral');
        @endphp
        <article class="case-task case-task-{{ $task->status }}" id="task-{{ $task->id }}" aria-labelledby="task-title-{{ $task->id }}">
            <div class="case-task-top"><div class="case-task-symbol"><i class="ti {{ $task->status === 'completed' ? 'ti-check' : 'ti-clipboard-text' }}" aria-hidden="true"></i></div><div class="case-task-identity"><span class="case-state {{ $stateTone }}">{{ $taskStatuses[$task->status] }}</span><h3 id="task-title-{{ $task->id }}">{{ $task->title }}</h3></div></div>
            <div class="case-task-meta"><span><i class="ti ti-user" aria-hidden="true"></i>{{ $task->assignee?->name ?? 'Wybierz wykonawcę' }}</span><span class="{{ !$taskClosed && $task->due_date?->isPast() && !$task->due_date?->isToday() ? 'case-overdue' : '' }}"><i class="ti ti-calendar" aria-hidden="true"></i>{{ $task->due_date ? 'Termin: '.$task->due_date->format('d.m.Y') : 'Termin nieustalony' }}</span>@if($task->completed_at)<span><i class="ti ti-circle-check" aria-hidden="true"></i>Wykonano {{ $task->completed_at->timezone('Europe/Warsaw')->format('d.m.Y H:i') }}</span>@endif</div>
            @if($task->description)<p class="o-body case-task-description">{{ $task->description }}</p>@endif
            @if($task->result)<div class="case-task-result"><strong>Wynik pracy</strong><p class="o-body">{{ $task->result }}</p></div>@endif
            @if(!$closed && ($canManage || ($task->assigned_to === auth()->id() && $task->status !== 'proposed')))
                <div class="case-task-actions o-actions">
                    @if($task->status === 'proposed' && $canManage)
                        @include('orders.task-quick-action', ['nextStatus'=>'todo', 'actionLabel'=>'Zatwierdź zadanie', 'actionIcon'=>'ti-check', 'primary'=>true])
                        @include('orders.task-quick-action', ['nextStatus'=>'cancelled', 'actionLabel'=>'Odrzuć propozycję', 'actionIcon'=>'ti-x', 'primary'=>false])
                    @elseif(in_array($task->status, ['todo', 'waiting']))
                        @include('orders.task-quick-action', ['nextStatus'=>'in_progress', 'actionLabel'=>'Rozpocznij pracę', 'actionIcon'=>'ti-player-play', 'primary'=>true])
                    @endif
                </div>
                <details class="case-disclosure case-task-edit"><summary><span><i class="ti ti-pencil" aria-hidden="true"></i>{{ $task->status === 'in_progress' ? 'Zapisz wynik lub zmień zadanie' : 'Edytuj szczegóły zadania' }}</span><i class="ti ti-chevron-down" aria-hidden="true"></i></summary>
                    <form method="POST" action="{{ route('orders.tasks.update', [$order, $task]) }}" class="o-form case-editor">@csrf @method('PUT')
                    @if($canManage)
                        <label>Tytuł zadania<input name="title" value="{{ $task->title }}" required maxlength="255"></label><label>Co trzeba zrobić<textarea name="description">{{ $task->description }}</textarea></label>
                        <div class="o-grid"><label>Wykonawca<select name="assigned_to"><option value="">Nieprzypisane</option>@foreach($workers->filter(fn($w) => $w->id === $order->owner_id || $order->members->contains('id', $w->id)) as $worker)<option value="{{ $worker->id }}" @selected($task->assigned_to === $worker->id)>{{ $worker->name }}</option>@endforeach</select></label><label>Termin<input name="due_date" type="date" value="{{ $task->due_date?->format('Y-m-d') }}"></label></div>
                    @endif
                        <label>Etap pracy<select name="status">@foreach($taskStatuses as $key => $label)@if($canManage || $key !== 'proposed')<option value="{{ $key }}" @selected($task->status === $key)>{{ $label }}</option>@endif @endforeach</select></label>
                        <label>Wynik pracy <span class="case-label-hint">Wymagany przy oznaczeniu jako wykonane</span><textarea name="result" rows="3" placeholder="Co zostało przygotowane lub ustalone?">{{ $task->result }}</textarea></label>
                        <div><button class="o-btn primary">Zapisz zadanie</button></div>
                    </form>
                </details>
            @endif
            @if($canManage && !$closed)
                <form method="POST" action="{{ route('orders.tasks.destroy', [$order, $task]) }}" onsubmit="return confirm('Usunąć to zadanie? Zarejestrowany czas pracy, dokumenty i historia pozostaną zachowane.');" data-no-draft>@csrf @method('DELETE')<input type="hidden" name="confirm_delete" value="1"><button type="submit" class="o-btn case-delete"><i class="ti ti-trash" aria-hidden="true"></i>Usuń zadanie</button></form>
            @endif
            <div class="case-draft-panel">
                @if($canManage && !$closed && !$taskClosed)<a class="o-btn" href="{{ route('orders.surveys.create', [$order, $task]) }}"><i class="ti ti-forms" aria-hidden="true"></i>Przygotuj ankietę dla klienta</a>@endif
                @foreach($task->surveys->sortByDesc('id') as $survey)<p><a class="o-btn" href="{{ route('orders.surveys.edit', [$order, $task, $survey]) }}">{{ $survey->submitted_at ? 'Zobacz odpowiedzi: ' : 'Ankieta: ' }}{{ $survey->title }}</a> <span class="o-muted">{{ ['draft'=>'Szkic','queued'=>'Oczekuje na AI','generating'=>'AI układa pytania','failed'=>'Do uzupełnienia','published'=>'Link udostępniony','completed'=>'Odpowiedzi otrzymane','revoked'=>'Link wyłączony'][$survey->status] ?? $survey->status }}</span></p>@endforeach
            </div>
            @include('orders.task-draft')
        </article>
    @empty
        <div class="case-empty"><span><i class="ti ti-clipboard-list" aria-hidden="true"></i></span><h3>Ułóż plan pracy dla tego zlecenia</h3><p>Dodaj zadanie samodzielnie albo poproś AI o propozycje na podstawie wiadomości klienta.</p><a class="o-btn" href="#messages">Przejdź do korespondencji <i class="ti ti-arrow-down" aria-hidden="true"></i></a></div>
    @endforelse
    </div>
    @if($canManage && !$closed)
        <details id="new-task" class="case-disclosure case-new-task"><summary><span><i class="ti ti-plus" aria-hidden="true"></i> Dodaj własne zadanie</span><i class="ti ti-chevron-down" aria-hidden="true"></i></summary>
            <form method="POST" action="{{ route('orders.tasks.store', $order) }}" class="o-form case-editor">@csrf
                <label>Nazwa zadania<input name="title" required maxlength="255" placeholder="Np. Przygotuj projekt umowy kupna-sprzedaży"></label><label>Opis i dane do pracy<textarea name="description" placeholder="Wpisz ustalenia i informacje potrzebne do wykonania zadania."></textarea></label>
                <div class="o-grid"><label>Wykonawca<select name="assigned_to"><option value="">Nieprzypisane</option>@foreach($workers->filter(fn($w) => $w->id === $order->owner_id || $order->members->contains('id', $w->id)) as $worker)<option value="{{ $worker->id }}" @selected($worker->id === $order->owner_id)>{{ $worker->name }}</option>@endforeach</select></label><label>Termin<input name="due_date" type="date"></label></div><div><button class="o-btn primary">Dodaj zadanie do planu</button></div>
            </form>
        </details>
    @endif
</section>
