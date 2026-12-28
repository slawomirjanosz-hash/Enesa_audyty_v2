@extends('emails.layout')
@section('mail-title', 'Twój profil został utworzony')
@section('mail-content')
<p>Twój profil został utworzony dla firmy <strong>{{$company->name}}</strong>.</p>
<table role="presentation" width="100%" cellpadding="12" cellspacing="0" style="border:1px solid {{$brandTint}};border-left:4px solid {{$brandColor}};table-layout:fixed"><tr><td width="30%">Login</td><td style="overflow-wrap:anywhere">{{$user->email}}</td></tr><tr><td>Ustaw hasło</td><td><a href="{{$passwordSetupUrl}}" style="color:{{$brandColor}};font-weight:bold">Ustaw własne hasło</a></td></tr></table>
<p>Link jest jednorazowy i wygaśnie po {{config('auth.passwords.'.config('auth.defaults.passwords').'.expire')}} minutach. Hasła nie są przesyłane e-mailem. Jeśli link wygaśnie, wybierz „Nie pamiętam hasła” na stronie logowania.</p>
<p><a href="{{route('login')}}" style="color:{{$brandColor}}">Przejdź do logowania</a></p>
@endsection
