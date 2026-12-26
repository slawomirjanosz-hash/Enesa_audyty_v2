@extends('layouts.app')
@section('page-title', 'Ankieta do zadania')
@push('styles')
@include('orders.style')
@endpush
@section('content')
<div class="orders" style="max-width:980px;margin:auto">
    <a class="o-btn" href="{{ route('orders.show', $order) }}#task-{{ $task->id }}">Wróć do zadania</a>
    <section class="o-card" style="margin-top:20px"><h1>Przygotuj ankietę dla klienta</h1><p class="o-muted">Zadanie: {{ $task->title }}</p>
        <p>Powiedz lub wpisz, o co chcesz zapytać. AI uporządkuje pytania, a Ty sprawdzisz formularz przed udostępnieniem.</p>
        @include('orders.flash')
        <form method="POST" action="{{ route('orders.surveys.store', [$order, $task]) }}" class="o-form">@csrf
            <label for="survey-instructions">Pytania i wskazówki<textarea id="survey-instructions" name="instructions" rows="10" maxlength="20000" required placeholder="Na przykład: zapytaj o dane sprzedającego i kupującego, markę samochodu, VIN, cenę i sposób zapłaty. VIN jako krótka odpowiedź, data przekazania jako data.">{{ old('instructions') }}</textarea></label>
            <div class="o-actions"><button type="button" class="o-btn" data-survey-dictate><i class="ti ti-microphone" aria-hidden="true"></i>Podyktuj pytania</button></div>
            <p class="o-muted">Dyktowanie zamienia głos na tekst. Dźwięk rozpoznaje usługa przeglądarki; aplikacja nie zapisuje nagrania. Po dyktowaniu sprawdź tekst i zakończ mikrofonem przy polu. Gdy przeglądarka nie obsługuje dyktowania, możesz wpisać pytania lub użyć mikrofonu klawiatury telefonu.</p>
            <div class="o-actions"><button class="o-btn primary" name="mode" value="ai">Zapisz i wygeneruj ankietę z AI</button><button class="o-btn" name="mode" value="manual">Utwórz ręcznie — po jednym pytaniu w wierszu</button></div>
            <p class="o-muted">Na tym etapie niczego nie wysyłamy i nie tworzymy publicznego linku.</p>
        </form>
    </section>
</div>
<script src="{{ asset('js/order-survey.js') }}?v={{ filemtime(public_path('js/order-survey.js')) }}" defer></script>
@endsection
