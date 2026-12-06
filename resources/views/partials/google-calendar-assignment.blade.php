@php($googleCalendarUsers = app(\App\Services\GoogleCalendarTaskService::class)->connectedUserIds())
@if(\App\Models\CompanySettings::moduleIsEnabled('calendar'))
@include('partials.google-calendar-assets')
<div class="google-calendar-assignment" data-google-calendar-assignment data-users="{{json_encode($googleCalendarUsers)}}" data-configured="{{app(\App\Services\GoogleCalendarService::class)->configured() ? 1 : 0}}" data-available="0" data-self="{{auth()->id()}}" @if(isset($googleAssigneeSelector)) data-assignee-selector="{{$googleAssigneeSelector}}" @endif>
    <label class="google-calendar-assignment-label"><input type="checkbox" name="google_calendar_sync" value="1" @checked(old('google_calendar_sync')) disabled> <span>Automatycznie dodaj do Google Calendar przypisanej osoby</span></label>
    <small data-google-calendar-assignment-help>Przypisana osoba musi połączyć swój Google Calendar.</small>
</div>
@endif
