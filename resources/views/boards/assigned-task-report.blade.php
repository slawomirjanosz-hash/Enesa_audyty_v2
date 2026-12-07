@once
@push('styles')<link rel="stylesheet" href="{{ asset('css/board-assigned-report.css') }}?v={{ filemtime(public_path('css/board-assigned-report.css')) }}">@endpush
@endonce
<details class="assigned-task-report">
    <summary>
        <span class="assigned-task-report-heading">Zlecone zadania · {{ $assignedTaskReport->count() }} informacji</span>
        @if($assignedTaskReport->isNotEmpty())
            @php($latest = $assignedTaskReport->first())
            <span class="assigned-task-report-preview report-{{ $latest['tone'] }}"><span title="{{ $latest['source_name'] }}">{{ $latest['source'] }}</span> #{{ $latest['id'] }} · {{ $latest['title'] }} · {{ $latest['people'] }} — {{ $latest['message'] }}</span>
        @else
            <span class="assigned-task-report-preview">Brak wykonanych lub przeterminowanych zadań zleconych innym.</span>
        @endif
    </summary>
    @if($assignedTaskReport->isNotEmpty())
        <ol class="assigned-task-report-list" aria-label="Wykonane i przeterminowane zadania zlecone innym" tabindex="0">
            @foreach($assignedTaskReport as $entry)
                <li class="report-{{ $entry['tone'] }}" title="{{ $entry['source'] }} #{{ $entry['id'] }} · {{ $entry['title'] }} · {{ $entry['people'] }} — {{ $entry['message'] }}">
                    <span><span title="{{ $entry['source_name'] }}">{{ $entry['source'] }}</span> #{{ $entry['id'] }} · {{ $entry['title'] }}</span>
                    <span class="assigned-task-report-people" title="{{ $entry['people'] }}">{{ $entry['people'] ?: 'Nieprzypisane' }}</span>
                    <strong>{{ $entry['message'] }}</strong>
                </li>
            @endforeach
        </ol>
    @endif
</details>
