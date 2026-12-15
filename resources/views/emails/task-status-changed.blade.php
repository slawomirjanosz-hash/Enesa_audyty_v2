@extends('emails.layout')
@section('mail-title', 'Zmiana statusu zadania')
@section('mail-content')
    @php($labels = ['todo' => 'To Do', 'in_progress' => 'W toku', 'done' => 'Zrobione'])
    <h2 style="font-size:17px;margin:0 0 12px;">{{ $taskTitle }}</h2>
    <p>Status zadania zmienił się z <strong>{{ $labels[$previousStatus] ?? $previousStatus }}</strong> na <strong>{{ $labels[$currentStatus] ?? $currentStatus }}</strong>.</p>
    @if($changedBy)<p>Zmienił(a): {{ $changedBy }}.</p>@endif
    <a href="{{ route('board.mine') }}" style="display:inline-block;margin-top:16px;background:{{ $brandColor }};color:#fff;padding:10px 20px;border-radius:8px;text-decoration:none;">Przejdź do Mojej tablicy</a>
@endsection
