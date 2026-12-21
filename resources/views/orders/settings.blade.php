@extends('layouts.app')
@section('page-title','Zlecenia — poczta i AI')
@section('content')
@include('orders.style')
<div class="orders"><h1>Poczta i AI</h1>@include('orders.navigation') @include('orders.flash')
<section class="o-card"><h2>Analiza zleceń</h2><p class="o-muted">AI proponuje zadania. Pracownik zatwierdza zakres i terminy. Ręczna obsługa działa również bez klucza.</p>
<form method="POST" action="{{ route('orders.settings.ai') }}" class="o-form" data-no-draft>@csrf
<div class="o-grid"><label>Dostawca<select name="provider"><option value="anthropic" @selected($ai->provider==='anthropic')>Anthropic</option><option value="openai" @selected($ai->provider==='openai')>OpenAI</option></select></label>
<label>Identyfikator modelu<input name="model" value="{{ $ai->model }}" maxlength="120" placeholder="Model dostępny na Twoim koncie API"></label></div>
<label>Klucz API<input type="password" name="api_key" autocomplete="new-password" placeholder="{{ $ai->api_key?'Klucz zapisany — zostaw puste, aby zachować':'Wprowadź klucz API' }}"></label>
<label class="o-check"><input type="checkbox" name="enabled" value="1" @checked($ai->enabled)> Włącz analizę wiadomości przez wybranego dostawcę</label>
<label class="o-check"><input type="checkbox" name="remove_key" value="1"> Usuń zapisany klucz</label>
<p class="o-muted">Włączenie analizy oznacza przekazywanie treści maili do wybranego dostawcy AI. Załączniki nie są analizowane.</p><button class="o-btn primary">Zapisz AI</button>
</form></section>
<section class="o-card"><h2>Skrzynki firmowe</h2>
<p class="o-muted">Odbiór obejmuje wyłącznie nadawców przypisanych w regułach. Połączenia z serwerami: {{ config('orders.real_mail')?'włączone':'wyłączone w konfiguracji instalacji' }}.</p>
@foreach($mailboxes as $box)
<div class="o-item"><h3>{{ $box->email }}</h3><span class="o-badge">{{ $box->enabled?'Aktywna':'Wyłączona' }}</span>
<p class="o-muted">IMAP: {{ $box->imap_host }}:{{ $box->imap_port }} · {{ $box->imap_encryption }}<br>SMTP: {{ $box->smtp_host }}:{{ $box->smtp_port }} · {{ $box->smtp_encryption }}</p>
<p>Test odbioru: {{ $box->imap_test_status ?? 'Nie wykonano' }}<br>Test SMTP: {{ $box->smtp_test_status ?? 'Nie wykonano' }}<br>Synchronizacja: {{ $box->sync_status ?? 'Nie wykonano' }}</p>
<div class="o-actions">@foreach(['imap'=>'Test odbioru','smtp'=>'Test SMTP'] as $kind=>$label)<form method="POST" action="{{ route('orders.settings.test',[$box,$kind]) }}">@csrf<button class="o-btn">{{ $label }}</button></form>@endforeach
<form method="POST" action="{{ route('orders.settings.sync',$box) }}">@csrf<button class="o-btn primary">Pobierz teraz</button></form></div>
<h4>Reguły nadawców</h4>
@foreach($box->senderRules as $rule)<p>{{ $rule->sender_email }} → {{ $rule->company?->name }} · {{ $rule->owner?->name }} · {{ $rule->enabled?'aktywna':'wyłączona' }}</p>@endforeach
<details><summary>Dodaj lub zmień regułę</summary><form method="POST" action="{{ route('orders.settings.rule',$box) }}" class="o-form">@csrf
<label>Dokładny adres nadawcy<input type="email" name="sender_email" required></label>
<div class="o-grid"><label>Klient<select name="company_id" required>@foreach($companies as $company)<option value="{{ $company->id }}">{{ $company->name }}</option>@endforeach</select></label>
<label>Prowadzący<select name="owner_id" required>@foreach($workers as $worker)<option value="{{ $worker->id }}">{{ $worker->name }}</option>@endforeach</select></label></div>
<label>Stawka godzinowa netto (PLN)<input name="hourly_rate" inputmode="decimal" value="0.00"></label>
<label class="o-check"><input type="checkbox" name="enabled" value="1" checked> Aktywna reguła</label>
<p class="o-muted">Wpisanie istniejącego adresu aktualizuje regułę. Nowe zlecenia otrzymają wskazanego klienta, prowadzącego i stawkę.</p><button class="o-btn">Zapisz regułę</button></form></details>
</div>@endforeach
<details><summary>Dodaj lub zmień skrzynkę</summary>
<form method="POST" action="{{ route('orders.settings.mailbox') }}" class="o-form" data-no-draft>@csrf
<label>Adres skrzynki<input name="email" type="email" required></label>
<div class="o-grid"><label>Serwer IMAP<input name="imap_host" required></label><label>Port IMAP<input name="imap_port" type="number" min="1" max="65535" value="993" required></label>
<label>Szyfrowanie IMAP<select name="imap_encryption"><option value="ssl">SSL/TLS</option><option value="tls">STARTTLS</option></select></label>
<label>Serwer SMTP<input name="smtp_host" required></label><label>Port SMTP<input name="smtp_port" type="number" min="1" max="65535" value="587" required></label>
<label>Szyfrowanie SMTP<select name="smtp_encryption"><option value="tls">STARTTLS</option><option value="ssl">SSL/TLS</option></select></label></div>
<label>Login<input name="username" autocomplete="off"></label><label>Hasło<input name="password" type="password" autocomplete="new-password"></label>
<label class="o-check"><input name="enabled" type="checkbox" value="1"> Aktywna skrzynka</label>
<p class="o-muted">Przy zmianie istniejącej skrzynki podaj ten sam adres. Puste pola loginu i hasła zachowują zapisane dane dostępowe.</p><button class="o-btn primary">Zapisz skrzynkę</button>
</form></details>
</section>
</div>
@endsection
