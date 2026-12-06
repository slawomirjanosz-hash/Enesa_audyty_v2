@php($googleTaskState = app(\App\Services\GoogleCalendarTaskService::class)->controls($googleTask, auth()->user()))
@if($googleTaskState)
@include('partials.google-calendar-assets')
<span class="google-calendar-task" data-google-calendar-task data-source-type="{{$googleTaskState['type']}}" data-source-id="{{$googleTaskState['id']}}" data-enabled="{{$googleTaskState['enabled'] ? 1 : 0}}" data-url="{{route('calendar.google.select')}}">
    <button type="button" class="google-calendar-task-button" data-google-calendar-toggle title="Twój kalendarz Google" aria-label="{{$googleTaskState['enabled'] ? 'Wyłącz synchronizację' : 'Synchronizuj z Google'}}: {{$googleTask->title}}"><i class="ti ti-brand-google" aria-hidden="true"></i> <span data-google-calendar-caption>{{$googleTaskState['enabled'] ? 'Synchronizacja włączona' : 'Synchronizuj'}}</span></button>
    <span class="google-calendar-task-message" role="status" data-google-calendar-message></span>
</span>
@endif
