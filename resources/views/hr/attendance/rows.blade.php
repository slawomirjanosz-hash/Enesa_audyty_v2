@foreach($sheet['rows'] as $row)
@php
    $entry = $row['entry'];
    $visible = $entry && !$entry->excluded_from_auto;
    $payload = ['work_date'=>$row['date']->toDateString(), 'status'=>$visible ? $entry->status : 'present', 'started_at'=>$visible ? substr((string)$entry->started_at,0,5) : $defaultHours['started_at'], 'finished_at'=>$visible ? substr((string)$entry->finished_at,0,5) : $defaultHours['finished_at'], 'notes'=>$visible ? $entry->notes : ''];
@endphp
<tr class="{{ $row['off'] ? 'attendance-off' : '' }}">
    <td data-sort-value="{{ $row['date']->toDateString() }}">{{ $row['date']->format('d.m') }} <small>{{ $row['date']->locale('pl')->shortDayName }}</small></td>
    <td>{{ $visible ? substr((string)$entry->started_at,0,5) : '—' }}</td>
    <td>{{ $visible ? substr((string)$entry->finished_at,0,5) : '—' }}</td>
    <td>{{ $visible ? (\App\Services\HrAttendanceService::STATUSES[$entry->status] ?? $entry->status) : ($row['off'] ?? '—') }} @if($visible && $entry->source==='automatic')<i class="ti ti-refresh" title="Wpis automatyczny" aria-label="Wpis automatyczny"></i>@endif</td>
    <td data-sort-value="{{ $row['minutes'] }}">{{ number_format($row['minutes']/60,2,',',' ') }}</td>
    <td>{{ $visible ? $entry->notes : '' }} @if($entry?->excluded_from_auto)<small>Pominięto automatyczne uzupełnianie.</small>@endif</td>
    <td><div class="attendance-actions">
        <button class="calendar-btn" type="button" onclick="editAttendance(@js($payload))" title="{{ $visible ? 'Popraw wpis' : 'Dodaj wpis' }}"><i class="ti ti-pencil"></i></button>
        @if($visible)<form method="POST" action="{{ route('hr.attendance.destroy',$entry) }}" onsubmit="return confirm('Usunąć wpis obecności?')">@csrf @method('DELETE')<input type="hidden" name="attendance_sheet" value="1"><button class="calendar-btn" title="Usuń wpis"><i class="ti ti-trash"></i></button></form>@endif
    </div></td>
</tr>
@endforeach
