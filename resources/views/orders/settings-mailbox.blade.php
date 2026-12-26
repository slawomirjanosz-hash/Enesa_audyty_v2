@extends('layouts.app')
@section('page-title', $mailbox->exists ? 'Edytuj połączenie skrzynki' : 'Dodaj skrzynkę pocztową')
@push('styles')
@include('orders.style')
@endpush
@section('content')
@include('orders.settings-style')
<div class="orders mail-form-page">
    <a class="mail-breadcrumb" href="{{ route('orders.settings', $mailbox->exists ? ['mailbox' => $mailbox->id] : []) }}"><i class="ti ti-arrow-left" aria-hidden="true"></i> Wróć do skrzynek</a>
    <div class="mail-header"><div><h1 class="mail-page-title">{{ $mailbox->exists ? 'Edytuj połączenie' : 'Dodaj skrzynkę pocztową' }}</h1><p class="mail-lead">{{ $mailbox->exists ? $mailbox->email : 'Dodaj nowy adres, z którego system ma odbierać korespondencję klientów.' }}</p></div></div>
    @include('orders.flash')
    <form method="POST" action="{{ $mailbox->exists ? route('orders.settings.mailbox.update', $mailbox) : route('orders.settings.mailbox') }}" class="o-card o-form" data-no-draft>
        @csrf @if($mailbox->exists) @method('PUT') @endif
        <fieldset class="mail-form-section"><legend>Adres skrzynki</legend><label for="mailbox-email">Adres e-mail<input id="mailbox-email" type="email" name="email" value="{{ old('email', $mailbox->email) }}" required maxlength="255" placeholder="biuro@kancelaria.pl"></label><p class="mail-field-hint">{{ $mailbox->exists ? 'Edytujesz wyłącznie tę skrzynkę. Jej reguły, wiadomości i historia pozostaną zachowane.' : 'Nowa skrzynka otrzyma własne reguły. Dodanie jej nie zmieni wcześniej podłączonych adresów.' }}</p></fieldset>
        <fieldset class="mail-form-section"><legend>Odbiór wiadomości · IMAP</legend><div class="mail-connection-grid">
            <label for="imap-host">Serwer IMAP<input id="imap-host" name="imap_host" value="{{ old('imap_host', $mailbox->imap_host) }}" required maxlength="255" placeholder="imap.twojadomena.pl"></label>
            <label for="imap-port">Port<input id="imap-port" name="imap_port" type="number" min="1" max="65535" value="{{ old('imap_port', $mailbox->imap_port) }}" required></label>
            <label for="imap-encryption">Szyfrowanie<select id="imap-encryption" name="imap_encryption"><option value="ssl" @selected(old('imap_encryption', $mailbox->imap_encryption) === 'ssl')>SSL/TLS</option><option value="tls" @selected(old('imap_encryption', $mailbox->imap_encryption) === 'tls')>STARTTLS</option></select></label>
        </div></fieldset>
        <fieldset class="mail-form-section"><legend>Odpowiadanie na wiadomości · SMTP</legend><div class="mail-connection-grid">
            <label for="smtp-host">Serwer SMTP<input id="smtp-host" name="smtp_host" value="{{ old('smtp_host', $mailbox->smtp_host) }}" required maxlength="255" placeholder="smtp.twojadomena.pl"></label>
            <label for="smtp-port">Port<input id="smtp-port" name="smtp_port" type="number" min="1" max="65535" value="{{ old('smtp_port', $mailbox->smtp_port) }}" required></label>
            <label for="smtp-encryption">Szyfrowanie<select id="smtp-encryption" name="smtp_encryption"><option value="tls" @selected(old('smtp_encryption', $mailbox->smtp_encryption) === 'tls')>STARTTLS</option><option value="ssl" @selected(old('smtp_encryption', $mailbox->smtp_encryption) === 'ssl')>SSL/TLS</option></select></label>
        </div><p class="mail-field-hint">Odpowiedzi będą wysyłane z tej samej skrzynki dopiero po zatwierdzeniu treści przez pracownika.</p></fieldset>
        <fieldset class="mail-form-section"><legend>Dane logowania do poczty</legend><div class="o-grid">
            <label for="mailbox-username">Login<input id="mailbox-username" name="username" autocomplete="off" maxlength="500" @required(!$mailbox->exists) placeholder="{{ $mailbox->exists ? 'Pozostaw puste, aby zachować zapisany login' : 'Zwykle pełny adres e-mail' }}"></label>
            <label for="mailbox-password">{{ $mailbox->exists ? 'Nowe hasło' : 'Hasło do poczty' }}<input id="mailbox-password" name="password" type="password" autocomplete="new-password" maxlength="2000" @required(!$mailbox->exists) placeholder="{{ $mailbox->exists ? 'Pozostaw puste, aby zachować zapisane hasło' : 'Wpisz hasło skrzynki' }}"></label>
        </div><p class="mail-field-hint">Dane dostępowe są szyfrowane. Przy edycji puste pola nie usuwają zapisanego loginu ani hasła.</p>
        <div class="mail-info"><i class="ti ti-info-circle" aria-hidden="true"></i><div>Gmail może wymagać osobnego hasła aplikacji zamiast zwykłego hasła konta. Jeśli test zgłasza ten problem, wygeneruj hasło w <a class="mail-help-link" href="https://myaccount.google.com/apppasswords" target="_blank" rel="noopener noreferrer">ustawieniach konta Google</a> i wpisz je tutaj.</div></div></fieldset>
        <label class="o-check mail-toggle-row"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $mailbox->enabled))> Włącz odbiór z tej skrzynki</label>
        <p class="mail-field-hint">Pobierane będą tylko wiadomości od nadawców z aktywnych reguł. Możesz najpierw zapisać ustawienia i wykonać test bez włączania odbioru.</p>
        <div class="mail-form-actions"><button class="o-btn primary" type="submit">{{ $mailbox->exists ? 'Zapisz zmiany' : 'Dodaj skrzynkę' }}</button>@if(config('orders.real_mail'))<button class="o-btn" type="submit" name="after_save" value="test_imap">Zapisz i przetestuj odbiór</button>@endif<a class="o-btn" href="{{ route('orders.settings', $mailbox->exists ? ['mailbox' => $mailbox->id] : []) }}">Anuluj</a></div>
    </form>
</div>
@endsection
