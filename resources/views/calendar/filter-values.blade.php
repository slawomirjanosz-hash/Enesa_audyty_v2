@foreach($calendarEventFilters as $filter => $value)
<input type="hidden" name="{{ $filter }}" value="{{ $value }}">
@endforeach
<input type="hidden" name="project_scope" value="{{ $projectScope }}">
@foreach($selectedProjectIds as $id)<input type="hidden" name="project_ids[]" value="{{ $id }}">@endforeach
