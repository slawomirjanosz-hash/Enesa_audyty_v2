@extends('emails.layout')
@section('mail-title', 'Nowy wniosek urlopowy')
@section('mail-content')
@if($canApprove)
<p>Masz nowy wniosek urlopowy do rozpatrzenia. Zaloguj się, aby zobaczyć szczegóły i zapisać decyzję.</p>
@else
<p>Pracownik złożył wniosek urlopowy. Otrzymujesz tę wiadomość informacyjnie jako jego przełożony. Wniosek rozpatruje wyznaczona osoba zatwierdzająca. Status i końcową decyzję możesz sprawdzić w systemie.</p>
@endif
<p><a href="{{route('hr.index', ['tab'=>'leaves', 'leave_scope'=>'team'])}}#leave-{{$leaveId}}">Otwórz wniosek urlopowy</a></p>
@endsection
