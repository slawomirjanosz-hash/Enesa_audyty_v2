@php($googleTaskState = app(\App\Services\GoogleCalendarTaskService::class)->controls($googleTask, auth()->user()))
@if($googleTaskState)
@include('partials.google-calendar-assets')
<span class="google-calendar-task" data-google-calendar-task data-source-type="{{$googleTaskState['type']}}" data-source-id="{{$googleTaskState['id']}}" data-enabled="{{$googleTaskState['enabled'] ? 1 : 0}}" data-url="{{route('calendar.google.select')}}" title="{{$googleTaskState['available'] ? 'Twój kalendarz Google' : 'Najpierw połącz swój Google Calendar w Moim profilu lub kalendarzu.'}}">
    <button type="button" class="google-calendar-task-button" data-google-calendar-toggle @disabled(!$googleTaskState['available']) title="{{$googleTaskState['available'] ? 'Twój kalendarz Google' : 'Nie połączono Google Calendar'}}" aria-label="{{$googleTaskState['available'] ? ($googleTaskState['enabled'] ? 'Wyłącz synchronizację' : 'Synchronizuj z Google') : 'Synchronizacja niedostępna — nie połączono Google Calendar'}}: {{$googleTask->title}}"><i class="ti ti-brand-google" aria-hidden="true"></i> <span data-google-calendar-caption>{{$googleTaskState['enabled'] ? 'Synchronizacja włączona' : 'Synchronizuj'}}</span></button>
    <span class="google-calendar-task-message" role="status" data-google-calendar-message></span>
</span>
@endif
