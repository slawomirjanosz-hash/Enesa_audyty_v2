@php($googleCalendarUsers = app(\App\Services\GoogleCalendarTaskService::class)->connectedUserIds())
@if($googleCalendarUsers)
@include('partials.google-calendar-assets')
<div class="google-calendar-assignment" data-google-calendar-assignment data-users="{{json_encode($googleCalendarUsers)}}" data-self="{{auth()->id()}}" @if(isset($googleAssigneeSelector)) data-assignee-selector="{{$googleAssigneeSelector}}" @endif hidden>
    <label class="google-calendar-assignment-label"><input type="checkbox" name="google_calendar_sync" value="1" @checked(old('google_calendar_sync')) disabled> <span>Automatycznie dodaj do Google Calendar przypisanej osoby</span></label>
</div>
@endif
