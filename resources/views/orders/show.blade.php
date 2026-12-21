@extends('layouts.app')
@section('page-title','Zlecenie')
@section('content')
@include('orders.style')
@include('orders.workspace-style')
@php
    $closed = in_array($order->status, ['completed', 'cancelled'], true);
    $proposed = $order->tasks->where('status','proposed')->count();
    $completed = $order->tasks->where('status','completed')->count();
    $activeTasks = $order->tasks->whereNotIn('status',['completed','cancelled'])->count();
@endphp
<div class="orders case-workspace">
    <a class="case-back" href="{{ route('orders.index') }}"><i class="ti ti-arrow-left" aria-hidden="true"></i>Wszystkie zlecenia<span>/ {{ $order->number() }}</span></a>
    @include('orders.flash')
    <header class="case-hero">
        <div class="case-hero-main"><div class="case-hero-kicker"><span class="case-eyebrow">PRZESTRZEŃ PRACY</span><span class="case-state {{ $closed ? 'neutral' : 'teal' }}">{{ $statuses[$order->status] }}</span></div><h1>{{ $order->title }}</h1><p class="case-client"><i class="ti ti-building-community" aria-hidden="true"></i>{{ $order->company->name }}</p>
            <div class="case-hero-meta"><span><i class="ti ti-user-circle" aria-hidden="true"></i>{{ $order->owner?->name ?? 'Prowadzący nieprzypisany' }}</span><span><i class="ti ti-calendar-event" aria-hidden="true"></i>{{ $order->due_date ? 'Termin: '.$order->due_date->format('d.m.Y') : 'Termin do ustalenia' }}</span></div>
            <details class="case-report-menu"><summary><i class="ti ti-file-analytics" aria-hidden="true"></i>Raporty i podsumowania<i class="ti ti-chevron-down" aria-hidden="true"></i></summary><div class="o-actions"><a class="o-btn" target="_blank" rel="noopener" href="{{ route('orders.report',[$order,'audience'=>'internal']) }}">Raport wewnętrzny</a><a class="o-btn" target="_blank" rel="noopener" href="{{ route('orders.report',[$order,'audience'=>'client']) }}">Raport dla klienta</a><a class="o-btn" href="{{ route('orders.report',[$order,'audience'=>'client','format'=>'pdf']) }}">Pobierz PDF</a></div></details>
        </div>
        <div class="case-focus"><span class="case-focus-icon"><i class="ti {{ $closed ? 'ti-circle-check' : 'ti-arrow-up-right' }}" aria-hidden="true"></i></span><p class="case-eyebrow">{{ $closed ? 'ZLECENIE ZAMKNIĘTE' : 'TWÓJ NASTĘPNY KROK' }}</p><h2>{{ $closed ? 'Praca podsumowana' : ($proposed ? 'Sprawdź propozycje zadań' : ($activeTasks ? 'Przejdź do pracy' : 'Ułóż plan działania')) }}</h2><p>{{ $closed ? 'Dokumenty i historia zlecenia są nadal dostępne poniżej.' : ($proposed ? 'Zdecyduj, które zadania należy wykonać. Projekt z AI może pomóc Ci zacząć.' : ($activeTasks ? 'Wybierz zadanie. Możesz przygotować projekt dokumentu albo zapisać wynik pracy.' : 'Dodaj zadanie lub poproś AI o propozycje na podstawie korespondencji.')) }}</p><a class="case-focus-button" href="{{ $closed ? '#history' : '#tasks' }}">{{ $closed ? 'Zobacz historię' : ($proposed ? 'Przejrzyj zadania' : 'Otwórz plan pracy') }}<i class="ti ti-arrow-right" aria-hidden="true"></i></a></div>
    </header>
    <div class="case-metrics"><a href="#tasks"><span class="case-metric-icon amber"><i class="ti ti-clipboard-check" aria-hidden="true"></i></span><div><strong>{{ $proposed }}</strong><span>do zatwierdzenia</span></div></a><a href="#tasks"><span class="case-metric-icon teal"><i class="ti ti-progress-check" aria-hidden="true"></i></span><div><strong>{{ $completed }} <small>/ {{ $order->tasks->count() }}</small></strong><span>zadań wykonanych</span></div></a><a href="#messages"><span class="case-metric-icon blue"><i class="ti ti-mail" aria-hidden="true"></i></span><div><strong>{{ $order->messages->count() }}</strong><span>wiadomości w sprawie</span></div></a></div>
    <nav class="o-tabs case-section-nav" aria-label="Sekcje zlecenia"><a href="#tasks"><i class="ti ti-list-check" aria-hidden="true"></i>Zadania</a><a href="#messages"><i class="ti ti-mail" aria-hidden="true"></i>Korespondencja</a><a href="#overview">Dane zlecenia</a><a href="#documents">Dokumenty</a><a href="#time">Czas i rozliczenie</a><a href="#proceedings">Postępowania i pisma</a><a href="#history">Historia</a></nav>
    @include('orders.tasks')
    @include('orders.messages')
    <section id="overview" class="o-card case-overview"><div class="case-section-heading"><div><p class="case-eyebrow">KONTEKST SPRAWY</p><h2>Dane i zakres zlecenia</h2></div><i class="ti ti-notes case-section-icon" aria-hidden="true"></i></div>
        <p class="o-body case-overview-description">{{ \Illuminate\Support\Str::limit($order->description ?? 'Uzupełnij opis, aby zespół wiedział, jaki jest cel zlecenia.', 500) }}</p>
        @if($order->assessment)<div class="case-assessment"><strong>Ustalenia prowadzącego</strong><p class="o-body">{{ $order->assessment }}</p></div>@endif
        @if($order->summary)<div class="case-assessment"><strong>Podsumowanie wyniku</strong><p class="o-body">{{ $order->summary }}</p></div>@endif
        @if($canManage)<details class="case-disclosure"><summary><span><i class="ti ti-pencil" aria-hidden="true"></i>Edytuj dane, zespół i zakres zlecenia</span><i class="ti ti-chevron-down" aria-hidden="true"></i></summary><div class="case-editor"><form method="POST" action="{{ route('orders.update',$order) }}" class="o-form">@csrf @method('PUT')
<label>Tytuł<input name="title" value="{{ old('title',$order->title) }}" required maxlength="255"></label>
<label>Opis zlecenia<textarea name="description">{{ old('description',$order->description) }}</textarea></label>
<div class="o-grid"><label>Status<select name="status">@foreach($statuses as $key=>$label)<option value="{{ $key }}" @selected(old('status',$order->status)===$key)>{{ $label }}</option>@endforeach</select></label>
<label>Planowany termin<input name="due_date" type="date" value="{{ old('due_date',$order->due_date?->format('Y-m-d')) }}"></label>
<label>Prowadzący<select name="owner_id">@foreach($workers as $worker)<option value="{{ $worker->id }}" @selected(old('owner_id',$order->owner_id)==$worker->id)>{{ $worker->name }}</option>@endforeach</select></label>
<label>Szacowany czas (minuty)<input name="estimated_minutes" type="number" min="0" max="1000000" value="{{ old('estimated_minutes',$order->estimated_minutes) }}"></label></div>
@if(app(\App\Modules\Orders\Services\OrderAccess::class)->allowed(auth()->user(),'orders.manage'))
<fieldset><legend>Zespół zlecenia</legend>@foreach($workers as $worker)<label class="o-check"><input type="checkbox" name="members[]" value="{{ $worker->id }}" @checked(in_array($worker->id,old('members',$order->members->pluck('id')->all())))> {{ $worker->name }}</label>@endforeach</fieldset>
@else @foreach($order->members as $member)<input type="hidden" name="members[]" value="{{ $member->id }}">@endforeach @endif
<label>Ocena zakresu i nakładu pracy<textarea name="assessment">{{ old('assessment',$order->assessment) }}</textarea></label>
<label>Podsumowanie wyniku (wymagane przy zakończeniu)<textarea name="summary">{{ old('summary',$order->summary) }}</textarea></label>
@if($canBill)<div class="o-grid"><label>Stawka godzinowa netto (PLN)<input name="hourly_rate" inputmode="decimal" value="{{ old('hourly_rate',number_format($order->hourly_rate_cents/100,2,'.','')) }}"></label>
<label>Uzgodniona kwota końcowa netto (PLN, opcjonalnie)<input name="fixed_amount" inputmode="decimal" value="{{ old('fixed_amount',$order->fixed_amount_cents!==null?number_format($order->fixed_amount_cents/100,2,'.',''):'') }}"></label></div>@endif
<button class="o-btn primary">Zapisz zlecenie</button>
</form></div></details>@endif
        @if($order->completed_at)<p class="o-muted">Zakończono {{ $order->completed_at->timezone('Europe/Warsaw')->format('d.m.Y H:i') }}</p>@endif
    </section>
<section id="documents" class="o-card"><h2>Dokumenty</h2>
<div class="o-scroll"><table class="o-table"><thead><tr><th>Plik</th><th>Etap</th><th>Wersja</th><th>Rozmiar</th><th>Dodano</th></tr></thead><tbody>
@forelse($order->documents as $document)<tr><td><a href="{{ route('orders.download',[$order,$document]) }}">{{ $document->original_filename }}</a></td><td>{{ ['source'=>'Źródłowy','draft'=>'Roboczy','approved'=>'Zatwierdzony'][$document->legal_stage] ?? 'Źródłowy' }}</td><td>{{ $document->legal_version }}</td><td data-sort-value="{{ $document->size }}">{{ $document->formattedSize() }}</td><td data-sort-value="{{ $document->created_at->timestamp }}">{{ $document->created_at->format('d.m.Y H:i') }}</td></tr>
@empty<tr><td colspan="5">Brak dokumentów.</td></tr>@endforelse</tbody></table></div>
@if(!$closed)<details><summary>Dodaj dokument lub kolejną wersję</summary><form method="POST" action="{{ route('orders.upload',$order) }}" enctype="multipart/form-data" class="o-form">@csrf
<label>Plik (do 25 MB)<input type="file" name="file" required></label><div class="o-grid"><label>Etap<select name="stage"><option value="source">Źródłowy</option><option value="draft">Roboczy</option><option value="approved">Zatwierdzony</option></select></label>
<label>Numer wersji<input name="version" type="number" min="1" value="1" required></label></div><button class="o-btn primary">Dodaj dokument</button></form></details>@endif
</section>
<section id="time" class="o-card"><h2>Czas i rozliczenie</h2>
<p>Zarejestrowano <strong>{{ number_format($order->times->sum('minutes')/60,2,',',' ') }} godz.</strong> ({{ $order->times->sum('minutes') }} min).</p>
@if($canBill)<div class="o-grid"><div><p class="o-muted">Wartość według stawek zapisanych przy pracy</p><h3>{{ number_format($order->recordedAmount()/100,2,',',' ') }} zł netto</h3></div><div><p class="o-muted">Proponowana kwota do rozliczenia</p><h3>{{ number_format(($order->fixed_amount_cents ?? $order->recordedAmount())/100,2,',',' ') }} zł netto</h3><p class="o-muted">{{ $order->fixed_amount_cents!==null?'Uzgodniona kwota końcowa':'Na podstawie czasu pracy' }}</p></div></div>@endif
<p class="o-muted">Zapis czasu zachowuje stawkę obowiązującą w chwili rejestracji. Zestawienie służy przygotowaniu rozliczenia.</p>
<div class="o-scroll"><table class="o-table"><thead><tr><th>Dzień</th><th>Pracownik</th><th>Czynność</th><th>Minuty</th>@if($canBill)<th>Stawka netto</th>@endif</tr></thead><tbody>
@forelse($order->times as $time)<tr><td data-sort-value="{{ $time->work_date->format('Y-m-d') }}">{{ $time->work_date->format('d.m.Y') }}</td><td>{{ $time->user?->name }}</td><td>{{ $time->description }}</td><td>{{ $time->minutes }}</td>@if($canBill)<td data-sort-value="{{ $time->hourly_rate_cents }}">{{ number_format($time->hourly_rate_cents/100,2,',',' ') }} zł</td>@endif</tr>@empty<tr><td colspan="{{ $canBill?5:4 }}">Brak zapisów czasu.</td></tr>@endforelse
</tbody></table></div>
@if(!$closed)<details><summary>Zarejestruj czas pracy</summary><form method="POST" action="{{ route('orders.time',$order) }}" class="o-form">@csrf
<div class="o-grid"><label>Dzień<input name="work_date" type="date" value="{{ today()->format('Y-m-d') }}" max="{{ today()->format('Y-m-d') }}" required></label><label>Czas w minutach<input name="minutes" type="number" min="1" max="1440" required></label></div>
<label>Zadanie (opcjonalnie)<select name="legal_order_task_id"><option value="">Całe zlecenie</option>@foreach($order->tasks as $task)<option value="{{ $task->id }}">{{ $task->title }}</option>@endforeach</select></label>
<label>Wykonana czynność<textarea name="description" required></textarea></label><button class="o-btn primary">Zapisz czas</button></form></details>@endif
</section>
<section id="proceedings" class="o-card"><h2>Postępowania i pisma sądowe</h2><p class="o-muted">Dane postępowań i dokumenty źródłowe do przygotowywania pism. Generowanie szablonów i składanie pism w KRZ będzie kolejnym etapem.</p>
@forelse($order->proceedings as $proceeding)<div class="o-item"><h3>{{ $proceeding->signature }}</h3><p>{{ $proceeding->court }} · {{ $proceeding->type }}</p><p class="o-muted">Identyfikator KRZ: {{ $proceeding->krz_reference ?? 'Nie podano' }}</p><p class="o-body">{{ $proceeding->participants }}</p><p class="o-body">{{ $proceeding->notes }}</p></div>@empty<p class="o-muted">Nie dodano postępowań.</p>@endforelse
@if($canManage && !$closed)<details><summary>Dodaj postępowanie</summary><form method="POST" action="{{ route('orders.proceedings',$order) }}" class="o-form">@csrf
<div class="o-grid"><label>Sąd<input name="court" maxlength="255" required></label><label>Sygnatura<input name="signature" maxlength="255" required></label><label>Rodzaj postępowania<input name="type" maxlength="255"></label><label>Identyfikator KRZ<input name="krz_reference" maxlength="255"></label></div>
<label>Uczestnicy i ich role<textarea name="participants"></textarea></label><label>Uwagi<textarea name="notes"></textarea></label><button class="o-btn primary">Dodaj postępowanie</button></form></details>@endif
</section>
<section id="history" class="o-card"><h2>Historia pracy</h2>
@if(!$closed)<form method="POST" action="{{ route('orders.note',$order) }}" class="o-form">@csrf<label>Notatka wewnętrzna<textarea name="note" required></textarea></label><button class="o-btn">Dodaj notatkę</button></form>@endif
@foreach($order->events->sortByDesc('id') as $event)<div class="o-item"><p class="o-muted">{{ $event->created_at->timezone('Europe/Warsaw')->format('d.m.Y H:i') }} · {{ $event->user?->name ?? 'System' }}</p><div class="o-body">{{ $event->description }}</div></div>@endforeach
</section>
</div>
<script src="{{ asset('js/order-workspace.js') }}" defer></script>
@endsection
