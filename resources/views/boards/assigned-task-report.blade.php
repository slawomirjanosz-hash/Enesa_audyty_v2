@once
@push('styles')<link rel="stylesheet" href="{{ asset('css/board-assigned-report.css') }}">@endpush
@endonce
<details class="assigned-task-report">
    <summary>
        <span class="assigned-task-report-heading">Zlecone zadania · {{ $assignedTaskReport->count() }} informacji</span>
        @if($assignedTaskReport->isNotEmpty())
            @php($latest = $assignedTaskReport->first())
            <span class="assigned-task-report-preview report-{{ $latest['tone'] }}">{{ $latest['source'] }} #{{ $latest['id'] }} · {{ $latest['title'] }} — {{ $latest['message'] }}</span>
        @else
            <span class="assigned-task-report-preview">Brak wykonanych lub przeterminowanych zadań zleconych innym.</span>
        @endif
    </summary>
    @if($assignedTaskReport->isNotEmpty())
        <ol class="assigned-task-report-list" aria-label="Wykonane i przeterminowane zadania zlecone innym" tabindex="0">
            @foreach($assignedTaskReport as $entry)
                <li class="report-{{ $entry['tone'] }}" title="{{ $entry['source'] }} #{{ $entry['id'] }} · {{ $entry['title'] }} — {{ $entry['message'] }}">
                    <span>{{ $entry['source'] }} #{{ $entry['id'] }} · {{ $entry['title'] }}</span>
                    <strong>{{ $entry['message'] }}</strong>
                </li>
            @endforeach
        </ol>
    @endif
</details>
