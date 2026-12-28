@extends('emails.layout')
@section('mail-title', $passwordChanged ? 'Ustaw nowe hasło' : 'Twoje konto zostało utworzone')
@section('mail-content')
<p>Utworzono konto lub przygotowano zmianę dostępu w systemie <strong>{{$companyName}}</strong>.</p>
<table role="presentation" width="100%" cellpadding="12" cellspacing="0" style="border:1px solid {{$brandTint}};border-left:4px solid {{$brandColor}};table-layout:fixed"><tr><td width="30%">Login</td><td style="overflow-wrap:anywhere">{{$login}}</td></tr><tr><td>Ustaw hasło</td><td><a href="{{$passwordSetupUrl}}" style="color:{{$brandColor}};font-weight:bold">Ustaw własne hasło</a></td></tr></table>
<p>Link jest jednorazowy i wygaśnie po {{config('auth.passwords.'.config('auth.defaults.passwords').'.expire')}} minutach. Hasła nie są przesyłane e-mailem. Jeśli link wygaśnie, wybierz „Nie pamiętam hasła” na stronie logowania.</p>
<p><a href="{{$loginUrl}}" style="color:{{$brandColor}}">Przejdź do logowania</a></p>
@endsection
