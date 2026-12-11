<div class="table-wrap"><table @if($board ?? false) data-server-sort="project,title,start,end,progress" @endif aria-label="Harmonogram klienta"><thead><tr>
@if($board ?? false)<th>Projekt</th>@endif
<th>Zadanie / etap</th><th>Początek</th><th>Termin</th><th>Postęp</th>
</tr></thead><tbody>
@forelse($tasks as $task)
<tr>
    @if($board ?? false)<td><a href="{{ route('client.projects.show', $task->project_id) }}">{{ $task->project->name }}</a></td>@endif
    <td>{{ $task->title }}@if($task->is_milestone)<small style="display:block;color:#6b7a70">Kamień milowy</small>@endif</td>
    <td data-sort-value="{{ $task->start_date?->format('Y-m-d') }}">{{ $task->start_date?->format('d.m.Y') ?? '—' }}</td>
    <td data-sort-value="{{ $task->due_date?->format('Y-m-d') }}">{{ $task->due_date?->format('d.m.Y') ?? '—' }}</td>
    <td data-sort-value="{{ $task->progress }}">{{ $task->progress }}%</td>
</tr>
@empty<tr><td colspan="{{ ($board ?? false) ? 5 : 4 }}" class="empty">Brak zadań w dostępnych harmonogramach.</td></tr>@endforelse
</tbody></table></div>
