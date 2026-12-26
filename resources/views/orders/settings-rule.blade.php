@extends('layouts.app')
@section('page-title', $rule->exists ? 'Edytuj regułę klienta' : 'Dodaj regułę klienta')
@push('styles')
@include('orders.style')
@include('orders.settings-style')
@endpush
@section('content')
<div class="orders mail-form-page">
    <a class="mail-breadcrumb" href="{{ $backUrl }}"><i class="ti ti-arrow-left" aria-hidden="true"></i> {{ $returnTo === 'client' ? 'Wróć do klienta' : 'Wróć do reguł poczty' }}</a>
    <div class="mail-header"><div><h1 class="mail-page-title">{{ $rule->exists ? 'Edytuj regułę klienta' : 'Dodaj regułę klienta' }}</h1><p class="mail-lead">Wybierz podłączoną skrzynkę i dokładny adres nadawcy. Jedna skrzynka może obsługiwać wielu klientów.</p></div></div>
    @include('orders.flash')
    <form method="POST" action="{{ $rule->exists ? route('orders.rules.update', $rule) : route('orders.rules.store') }}" class="o-card o-form">
        @csrf @if($rule->exists) @method('PUT') @endif
        <input type="hidden" name="return_to" value="{{ $returnTo }}">
        @if($rule->exists)<input type="hidden" name="mailbox_id" value="{{ $rule->mailbox_id }}"><p><strong>Skrzynka odbierająca:</strong> {{ $mailbox?->email }}</p>
        @else<label for="rule-mailbox">Skrzynka odbierająca<select id="rule-mailbox" name="mailbox_id" required><option value="">Wybierz skrzynkę</option>@foreach($mailboxes as $choice)<option value="{{ $choice->id }}" @selected((string) old('mailbox_id', $rule->mailbox_id ?? ($mailboxes->count() === 1 ? $mailboxes->first()->id : null)) === (string) $choice->id)>{{ $choice->email }}{{ $choice->enabled ? '' : ' — odbiór wstrzymany' }}</option>@endforeach</select></label>@endif
        @if($mailboxes->isEmpty())<p class="mail-info warning">Brak podłączonych skrzynek. Poproś superadmina o dodanie połączenia pocztowego.</p>@endif
        <label for="rule-sender">Dokładny adres nadawcy<input id="rule-sender" name="sender_email" type="email" value="{{ old('sender_email', $rule->sender_email) }}" required maxlength="255" placeholder="jan.kowalski@firma.pl"><span class="mail-field-hint">Wiadomości od tego adresu będą tworzyć zlecenia dla wskazanego klienta. Innych nadawców dodaj jako kolejne reguły.</span></label>
        <div class="o-grid"><label for="rule-company">Klient<select id="rule-company" name="company_id" required><option value="">Wybierz klienta</option>@foreach($companies as $company)<option value="{{ $company->id }}" @selected((string) old('company_id', $rule->company_id) === (string) $company->id)>{{ $company->name }}</option>@endforeach</select></label>
        <label for="rule-owner">Osoba odpowiedzialna<select id="rule-owner" name="owner_id" required><option value="">Wybierz prowadzącego</option>@foreach($workers as $worker)<option value="{{ $worker->id }}" @selected((string) old('owner_id', $rule->owner_id ?? auth()->id()) === (string) $worker->id)>{{ $worker->name }}</option>@endforeach</select></label></div>
        @if($companies->isEmpty())<div class="mail-info warning">Najpierw <a class="mail-help-link" href="{{ route('orders.clients') }}">dodaj klienta</a>, którego ma obsługiwać ta reguła.</div>@else<p class="mail-field-hint">Brakuje klienta na liście? <a class="mail-help-link" href="{{ route('orders.clients') }}">Przejdź do klientów</a>.</p>@endif
        <label for="rule-rate">Stawka godzinowa netto (zł)<input id="rule-rate" name="hourly_rate" inputmode="decimal" value="{{ old('hourly_rate', number_format($rule->hourly_rate_cents / 100, 2, '.', '')) }}"><span class="mail-field-hint">Stawka początkowa dla nowych zleceń tego klienta. Wpisz 0, jeśli kwotę ustalasz później.</span></label>
        <label class="o-check mail-toggle-row"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $rule->enabled))> Reguła aktywna</label>
        <p class="mail-field-hint">Wstrzymana reguła nie pobiera nowych wiadomości. Zmiana reguły nie zmienia wcześniejszych zleceń i zapisanej historii.</p>
        <div class="mail-form-actions"><button class="o-btn primary" @disabled($companies->isEmpty() || $workers->isEmpty() || $mailboxes->isEmpty())>{{ $rule->exists ? 'Zapisz zmiany reguły' : 'Dodaj regułę' }}</button><a class="o-btn" href="{{ $backUrl }}">Anuluj</a></div>
    </form>
</div>
@endsection
