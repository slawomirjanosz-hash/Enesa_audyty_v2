@extends('layouts.app')
@section('title', 'Google Calendar')
@section('page-title', 'Kalendarz · Google')
@push('styles')
<link rel="stylesheet" href="{{asset('css/calendar-controls.css')}}">
<style>
.google-calendar-page{max-width:1100px;margin:0 auto}.google-calendar-head,.google-calendar-actions{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}.google-calendar-card{background:#fff;border:1px solid #e4e0d7;border-radius:12px;padding:22px;margin:18px 0}.google-calendar-card h2{font-size:18px;margin:0 0 12px}.google-calendar-card p{font-size:13px;line-height:1.6;color:#68756e;margin:8px 0}.google-calendar-actions{justify-content:flex-start}.google-calendar-actions form{margin:0}.google-calendar-items{list-style:none;padding:0;margin:16px 0 0}.google-calendar-items li{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:14px 0;border-top:1px solid #e8e4db}.google-calendar-items strong{display:block;font-size:14px;overflow-wrap:anywhere}.google-calendar-items small{display:block;margin-top:5px;color:#68756e}.google-calendar-message{border:1px solid #b7d9c4;border-radius:8px;background:#edf8f1;padding:12px;margin:14px 0;font-size:13px}.google-calendar-error{background:#fff8e8;border-color:#e4c78b}.google-calendar-month{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-top:12px}.google-calendar-month input{padding:8px;border:1px solid #d8d3c8;border-radius:7px;font:inherit}.google-calendar-card code{overflow-wrap:anywhere}@media(max-width:600px){.google-calendar-card{padding:16px}.google-calendar-items li{align-items:flex-start;flex-direction:column}}
</style>
@endpush
@section('content')
<div class="google-calendar-page">
    <div class="google-calendar-head"><h1>Google Calendar</h1><a class="calendar-btn" href="{{route('calendar.index',['month'=>$month])}}">Wróć do kalendarza</a></div>
    @if(session('success'))<div class="google-calendar-message" role="status">{{session('success')}}</div>@endif
    @if(session('error'))<div class="google-calendar-message google-calendar-error" role="alert">{{session('error')}}</div>@endif
    @if($errors->any())<div class="google-calendar-message google-calendar-error" role="alert">{{$errors->first()}}</div>@endif
    <section class="google-calendar-card">
        <h2>Mój kalendarz Google</h2>
        <p>Wybierz zadania i spotkania, które chcesz widzieć na telefonie. Utworzymy osobny kalendarz „{{$appBrand?->name ?: config('app.name')}} — praca”. Prywatne kalendarze nie są odczytywane.</p>
        <p>Edytuj terminy w naszej aplikacji. Wybrane wpisy aktualizujemy co 5 minut. Wpisy z godziną trwają w Google umownie 1 godzinę; pozostałe są całodniowe.</p>
        @if(!$google->configured())
            <p>Połączenie z Google nie zostało jeszcze skonfigurowane przez administratora.</p>
        @elseif($google->canConnect(auth()->user()))
            @if($connection)
                <p><strong>Google jest połączone.</strong> Ostatnia synchronizacja: {{$connection->synced_at?->timezone('Europe/Warsaw')->format('d.m.Y H:i') ?? 'oczekuje na pierwszą aktualizację'}}.</p>
                @if($connection->sync_error)<div class="google-calendar-message google-calendar-error" role="alert">{{$connection->sync_error}}</div>@endif
            @endif
            <div class="google-calendar-actions">
                @if($connection)<form method="POST" action="{{route('calendar.google.sync')}}">@csrf<button class="calendar-btn">Synchronizuj teraz</button></form>@endif
                <form method="POST" action="{{route('calendar.google.connect')}}" @if($connection) onsubmit="return confirm('Utworzyć nowe połączenie? Wybrane wpisy trafią do nowego kalendarza. Dotychczasowy kalendarz Google pozostanie bez dalszych aktualizacji.')" @endif>@csrf<button class="calendar-btn">{{$connection ? 'Połącz ponownie' : 'Połącz z Google'}}</button></form>
                @if($connection)<form method="POST" action="{{route('calendar.google.disconnect')}}" onsubmit="return confirm('Odłączyć Google? Dotychczasowe wpisy zostaną w Google, ale nie będą już aktualizowane.')">@csrf @method('DELETE')<button class="calendar-btn">Odłącz Google</button></form>@endif
            </div>
        @else
            <p>To konto ma dostęp wyłącznie do odczytu. Łączenie i synchronizacja są niedostępne.</p>
        @endif
    </section>
    <section class="google-calendar-card">
        <h2>Wybierz wpisy do synchronizacji</h2>
        <form class="google-calendar-month" method="GET" action="{{route('calendar.google.index')}}"><label for="google-month">Miesiąc</label><input id="google-month" type="month" name="month" value="{{$month}}" required><button class="calendar-btn">Pokaż</button></form>
        <ul class="google-calendar-items">
            @forelse($entries as $entry)
                @php($type = $entry instanceof \App\Models\BoardTask ? 'meeting' : 'task')
                @php($item = $selected->get($type.':'.$entry->id))
                <li>
                    <div><strong>{{$entry->title}}</strong><small>{{$entry->due_date->format('d.m.Y')}} {{substr((string)$entry->scheduled_time,0,5)}} · {{$entry->calendar_kind === 'meeting' ? 'Spotkanie' : 'Zadanie'}} @if($item?->enabled) · Synchronizacja włączona @elseif($item) · Oczekuje na usunięcie z Google @endif</small></div>
                    @if($connection && $google->configured() && $google->canConnect(auth()->user()))
                        <form method="POST" action="{{route('calendar.google.select')}}">@csrf<input type="hidden" name="source_type" value="{{$type}}"><input type="hidden" name="source_id" value="{{$entry->id}}"><input type="hidden" name="enabled" value="{{$item?->enabled ? 0 : 1}}"><button class="calendar-btn" aria-label="{{$item?->enabled ? 'Wyłącz' : 'Włącz'}} synchronizację: {{$entry->title}}">{{$item?->enabled ? 'Wyłącz synchronizację' : 'Synchronizuj z Google'}}</button></form>
                    @endif
                </li>
            @empty<li>Brak własnych zadań i spotkań z terminem w tym miesiącu.</li>@endforelse
        </ul>
    </section>
</div>
@endsection

