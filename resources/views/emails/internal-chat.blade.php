@extends('emails.layout')
@section('mail-title', $taskQuestion ? 'Pytanie o zadanie' : 'Wiadomość na czacie')
@section('mail-content')
<p>{{ $senderName }} wysyła {{ $taskQuestion ? 'pytanie dotyczące zadania' : 'wiadomość' }}.</p>
<p>Otwórz czat w programie, aby przeczytać treść i odpowiedzieć.</p>
<a href="{{ route('board.mine', ['chat' => $conversationId]) }}" style="display:inline-block;background:{{ $brandColor }};color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none">Otwórz rozmowę</a>
@endsection
