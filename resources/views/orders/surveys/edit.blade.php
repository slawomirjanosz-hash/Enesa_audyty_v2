@extends('layouts.app')
@section('page-title', 'Ankieta do zadania')
@push('styles')
@include('orders.style')
@endpush
@section('content')
<div class="orders" style="max-width:980px;margin:auto">
<a class="o-btn" href="{{ route('orders.show', $order) }}#task-{{ $task->id }}">Wróć do zadania</a>
<section class="o-card" style="margin-top:20px"><h1>{{ $survey->title }}</h1><p class="o-muted">Zadanie: {{ $task->title }}</p>@include('orders.flash')
@if(in_array($survey->status, ['queued', 'generating']))
    <div data-survey-poll="{{ route('orders.surveys.status', [$order, $task, $survey]) }}" role="status"><h2>AI układa pytania</h2><p>Za chwilę otworzy się formularz do sprawdzenia. Link dla klienta jeszcze nie istnieje.</p></div>
@elseif(in_array($survey->status, ['draft', 'failed']) && $canEdit)
    @if($survey->status === 'failed')<p class="o-notice">Nie udało się wygenerować pytań. Możesz ułożyć je ręcznie poniżej albo utworzyć nową ankietę.</p>@endif
    <p>Popraw treść i rodzaje odpowiedzi. Publikacja zapisze dokładnie pytania widoczne w tym formularzu.</p>
    <form method="POST" action="{{ route('orders.surveys.update', [$order, $task, $survey]) }}" class="o-form">@csrf @method('PUT')
        <label>Tytuł widoczny dla odbiorcy<input name="title" value="{{ old('title', $survey->title) }}" required maxlength="255"></label>
        <label>Wstęp do ankiety<textarea name="intro" rows="3" maxlength="3000">{{ old('intro', $survey->intro) }}</textarea></label>
        <div data-survey-questions>@foreach(array_values(old('questions', $survey->questions ?: [['label' => '', 'type' => 'long', 'required' => true]])) as $index => $q)@include('orders.surveys.question')@endforeach</div>
        <button type="button" class="o-btn" data-survey-add>Dodaj pytanie</button>
        <template data-survey-question-template>@include('orders.surveys.question', ['index' => '__INDEX__', 'q' => ['label' => '', 'type' => 'long', 'required' => true]])</template>
        <hr><label>Ważność linku w dniach<input type="number" name="days" min="1" max="90" value="{{ old('days', 14) }}"></label>
        <label class="o-check"><input type="checkbox" name="confirm_publish" value="1"> Sprawdziłem pytania. Osoba posiadająca link będzie mogła jednorazowo przesłać odpowiedzi bez logowania.</label>
        <div class="o-actions"><button class="o-btn" name="intent" value="save">Zapisz szkic</button><button class="o-btn primary" name="intent" value="publish">Zapisz i utwórz link dla klienta</button></div>
    </form>
@else
    <p class="o-body">{{ $survey->intro }}</p>
    @if($survey->publicUrl() && $survey->available())
        <div class="o-notice"><strong>Link gotowy do wysłania</strong><p>Ważny do {{ $survey->expires_at->timezone('Europe/Warsaw')->format('d.m.Y H:i') }}. Nie wysłano go automatycznie.</p>
        <label>Adres ankiety<input data-dictation="off" data-survey-link readonly value="{{ $survey->publicUrl() }}" style="width:100%;padding:10px"></label>
        <div class="o-actions"><button type="button" class="o-btn primary" data-survey-copy>Skopiuj link</button><a class="o-btn" href="{{ $survey->publicUrl() }}" target="_blank" rel="noopener noreferrer">Otwórz ankietę</a></div><p data-survey-copy-status role="status"></p></div>
    @elseif(!$survey->submitted_at)<p class="o-notice">Link jest wyłączony, wygasł albo zadanie zostało zamknięte.</p>@endif
    @if($survey->submitted_at)<h2>Otrzymane odpowiedzi</h2><p>Osoba wskazana przez wypełniającego: <strong>{{ $survey->respondent_name }}</strong> · {{ $survey->submitted_at->timezone('Europe/Warsaw')->format('d.m.Y H:i') }}</p>@else<h2>Pytania w ankiecie</h2>@endif
    @foreach($survey->questions ?? [] as $q)<div class="o-item"><h3>{{ $loop->iteration }}. {{ $q['label'] }}</h3>@if($survey->submitted_at)<p class="o-body">{{ $survey->answers[$q['id']] ?? 'Nie podano' }}</p>@else<p class="o-muted">{{ $types[$q['type']] }} · {{ $q['required'] ? 'Wymagane' : 'Opcjonalne' }}</p>@endif</div>@endforeach
    @if($canEdit && $survey->public_token)<form method="POST" action="{{ route('orders.surveys.revoke', [$order, $task, $survey]) }}" onsubmit="return confirm('Wyłączyć ten link? Otrzymane odpowiedzi pozostaną zachowane.');" style="margin-top:20px">@csrf<input type="hidden" name="confirm_revoke" value="1"><button class="o-btn">Wyłącz link</button></form>@endif
@endif
</section>
</div>
<script src="{{ asset('js/order-survey.js') }}?v={{ filemtime(public_path('js/order-survey.js')) }}" defer></script>
@endsection
