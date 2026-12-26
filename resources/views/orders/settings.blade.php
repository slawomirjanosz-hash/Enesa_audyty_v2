@extends('layouts.app')
@section('page-title','Ustawienia poczty')
@push('styles')
@include('orders.style')
@endpush
@section('content')
@include('orders.settings-style')
<div class="orders">
    <div class="mail-header">
        <div><h1 class="mail-page-title">Ustawienia poczty</h1><p class="mail-lead">Wybierz skrzynkę i określ, od których klientów pobierać wiadomości oraz komu przydzielać nowe zlecenia.</p></div>
        @if($section === 'mailboxes')<a class="o-btn primary" href="{{ route('orders.settings.mailbox.create') }}"><i class="ti ti-plus" aria-hidden="true"></i> Dodaj skrzynkę</a>@endif
    </div>
    @include('orders.navigation')
    @include('orders.flash')
    <nav class="mail-local-tabs" aria-label="Ustawienia poczty">
        <a href="{{ route('orders.settings') }}" @if($section === 'mailboxes') aria-current="page" @endif>Podłączone skrzynki <span class="o-muted">({{ $mailboxes->count() }})</span></a>
        <a href="{{ route('orders.settings', ['section' => 'analysis']) }}" @if($section === 'analysis') aria-current="page" @endif>Analiza wiadomości (AI)</a>
    </nav>
    @if($section === 'analysis')
        <section class="o-card mail-ai-card">
            <div class="mail-section-head"><div><h2>Asystent zleceń</h2><p class="o-muted">AI analizuje korespondencję i przygotowuje dokument albo jedną prośbę o brakujące dane.</p></div><span class="mail-state {{ $ai->enabled ? 'active' : '' }}">{{ $ai->enabled ? 'Analiza włączona' : 'Analiza wyłączona' }}</span></div>
            <div class="mail-ai-explanation">
                <article><strong>1. Wiadomość klienta</strong><p>System pobiera tylko wiadomości od nadawców z aktywnych reguł wybranej skrzynki.</p></article>
                <article><strong>2. Dokument lub uzupełnienie danych</strong><p>Przy kompletnych danych AI przygotowuje projekt dokumentu; istotne braki zbiera w jednej prośbie. Załączniki nie są analizowane.</p></article>
                <article><strong>3. Twoja decyzja</strong><p>Sprawdzasz dokument lub szkic maila i decydujesz o wysyłce. AI nie tworzy dodatkowych zadań.</p></article>
            </div>
            <p class="o-muted mail-provider">{{ $ai->ready() ? 'AI jest skonfigurowane.' : 'AI wymaga konfiguracji przez administratora.' }} @if($ai->ready()) Dostawca: {{ $ai->provider === 'anthropic' ? 'Anthropic' : 'OpenAI' }}.@endif Ręczna obsługa zleceń pozostaje dostępna.</p>
            <form method="POST" action="{{ route('orders.settings.ai') }}" class="o-form" data-no-draft>
                @csrf
                <label class="o-check mail-toggle-row"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $ai->enabled)) @disabled(!$ai->ready())> Automatycznie analizuj pobrane wiadomości</label>
                <p class="o-muted">Włączenie tej opcji oznacza przekazywanie treści pobranych wiadomości do dostawcy AI wskazanego powyżej.</p>
                <div class="mail-form-actions"><button class="o-btn primary" type="submit">Zapisz ustawienia analizy</button></div>
            </form>
        </section>
    @else
        @unless(config('orders.real_mail'))<div class="mail-info warning"><i class="ti ti-alert-circle" aria-hidden="true"></i><div>Połączenia z pocztą są wyłączone w konfiguracji instalacji. Możesz skonfigurować skrzynki i reguły; testy i pobieranie będą dostępne po włączeniu połączeń przez administratora.</div></div>@endunless
        @if($mailboxes->isEmpty())
            <section class="o-card"><div class="mail-empty"><i class="ti ti-mail" aria-hidden="true"></i><h2>Podłącz pierwszą skrzynkę</h2><p>Dodaj adres, z którego kancelaria ma odbierać wiadomości. Następnie przypisz do niego reguły klientów — np. pięciu nadawców, z których każdy trafia do innego klienta.</p><a class="o-btn primary" href="{{ route('orders.settings.mailbox.create') }}">Dodaj pierwszą skrzynkę</a></div></section>
        @else
        <div class="mail-workspace">
            <aside class="o-card mail-sidebar"><h2>Twoje skrzynki</h2><nav aria-label="Wybierz skrzynkę">
                @foreach($mailboxes as $box)
                    <a class="mail-box-link" href="{{ route('orders.settings', ['mailbox' => $box->id]) }}" @if($selectedMailbox->id === $box->id) aria-current="page" @endif><strong>{{ $box->email }}</strong><span class="mail-state {{ $box->enabled ? 'active' : '' }}">{{ $box->enabled ? 'Odbiór włączony' : 'Odbiór wstrzymany' }}</span><small>Reguły klientów: {{ $box->senderRules->count() }} · aktywne: {{ $box->senderRules->where('enabled', true)->count() }}</small></a>
                @endforeach
            </nav></aside>
            <div class="mail-detail">
                @php
                    $box = $selectedMailbox;
                @endphp
                <section class="o-card" aria-labelledby="mailbox-heading">
                    <div class="mail-section-head"><div><h2 id="mailbox-heading">{{ $box->email }}</h2><span class="mail-state {{ $box->enabled ? 'active' : '' }}">{{ $box->enabled ? 'Odbiór włączony' : 'Odbiór wstrzymany' }}</span></div><a class="o-btn" href="{{ route('orders.settings.mailbox.edit', $box) }}"><i class="ti ti-settings" aria-hidden="true"></i> Edytuj połączenie</a></div>
                    <form id="mail-range" method="POST" action="{{ route('orders.settings.import-range', $box) }}" class="o-form">@csrf
                        <strong>Zakres pobierania poczty</strong>
                        <div class="mail-connection-grid"><label>Od — wymagane<input type="date" name="import_from" value="{{ old('import_from', $box->import_from?->format('Y-m-d') ?? today('Europe/Warsaw')->format('Y-m-d')) }}" required></label><label>Do — opcjonalnie<input type="date" name="import_until" value="{{ old('import_until', $box->import_until?->format('Y-m-d')) }}"></label></div>
                        <p class="mail-field-hint">Obie daty obejmują cały wskazany dzień. Puste „Do” pozwala dalej odbierać nowe odpowiedzi. Ustawiona data końcowa ogranicza także automatyczne pobieranie.</p>
                        <div class="o-actions"><label class="o-check"><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $box->import_from ? $box->enabled : true))> Odbieraj automatycznie w tym zakresie</label><button class="o-btn" name="action" value="save">Zapisz zakres</button><button class="o-btn primary" name="action" value="fetch" @disabled(!config('orders.real_mail') || !$box->senderRules->where('enabled', true)->count())>Zapisz zakres i pobierz</button></div>
                    </form>
                    <p class="mail-operation-note">Pobieramy wyłącznie maile od nadawców z aktywnych reguł i z wybranego okresu. Stan przeczytania pozostaje bez zmian.</p>
                    <div class="mail-status-grid" id="connection">
                        @foreach(['imap' => 'Odbiór wiadomości', 'smtp' => 'Połączenie do wysyłania', 'sync' => 'Ostatnie pobranie'] as $kind => $label)
                            @php
                                $status = $kind === 'sync' ? $box->sync_status : $box->{$kind.'_test_status'};
                                $ok = $status && (str_starts_with($status, 'Połączenie poprawne') || str_starts_with($status, 'Pobrano poprawnie'));
                            @endphp
                            <div class="mail-status-card {{ $status && !$ok ? 'failure' : '' }}"><strong>{{ $label }}</strong><span class="mail-state {{ $ok ? 'active' : ($status ? 'warning' : '') }}">{{ $ok ? 'Poprawnie' : ($status ? 'Wymaga uwagi' : 'Nie sprawdzono') }}</span><p>{{ $status ?? ($kind === 'sync' ? 'Nie pobrano jeszcze wiadomości.' : 'Wykonaj test po zapisaniu danych połączenia.') }}</p>
                            @if($kind !== 'sync')<form method="POST" action="{{ route('orders.settings.test', [$box, $kind]) }}" style="margin-top:12px">@csrf<button class="o-btn" @disabled(!config('orders.real_mail'))>{{ $kind === 'imap' ? 'Test odbioru' : 'Test SMTP' }}</button></form>@else @if($box->synced_at)<p>{{ $box->synced_at->format('d.m.Y H:i') }}</p>@endif @endif
                            </div>
                        @endforeach
                    </div>
                    <form method="POST" action="{{ route('orders.settings.mailbox.destroy', $box) }}" onsubmit="return confirm('Usunąć połączenie tej skrzynki, jej dane logowania i reguły? Pobrane wiadomości, zlecenia, dokumenty i historia pozostaną zachowane. Poczta na serwerze nie zostanie usunięta.');" data-no-draft>
                        @csrf @method('DELETE')
                        <input type="hidden" name="confirm_delete" value="1">
                        <button class="o-btn mail-delete" type="submit"><i class="ti ti-trash" aria-hidden="true"></i> Usuń skrzynkę</button>
                    </form>
                    <p class="mail-operation-note">Test SMTP sprawdza samo połączenie — nie wysyła wiadomości do klientów. Przy błędzie wybierz <a class="mail-help-link" href="{{ route('orders.settings.mailbox.edit', $box) }}">Edytuj połączenie</a>.</p>
                </section>
                <section class="o-card" aria-labelledby="rules-heading">
                    <div class="mail-section-head"><div><h2 id="rules-heading">Reguły klientów</h2><p class="o-muted">Reguły dotyczą wyłącznie skrzynki <strong>{{ $box->email }}</strong>. Każdy nadawca może mieć innego klienta, prowadzącego i stawkę.</p></div><a class="o-btn primary" href="{{ route('orders.settings.rule.create', $box) }}"><i class="ti ti-plus" aria-hidden="true"></i> Dodaj regułę</a></div>
                    @if($box->senderRules->isEmpty())<div class="mail-empty"><h2>Wskaż pierwszego nadawcę</h2><p>Bez aktywnych reguł żadna wiadomość nie zostanie pobrana. Dodaj adres klienta, z którego korespondencja ma tworzyć zlecenia.</p><a class="o-btn" href="{{ route('orders.settings.rule.create', $box) }}">Dodaj pierwszą regułę</a></div>
                    @else
                    <div class="o-scroll" tabindex="0" aria-label="Reguły klientów tej skrzynki"><table class="o-table mail-rules-table"><thead><tr><th>Nadawca</th><th>Klient</th><th>Prowadzący</th><th>Stawka netto / h</th><th>Status</th><th data-no-sort>Akcje</th></tr></thead><tbody>
                        @foreach($box->senderRules as $rule)<tr><td class="mail-sender">{{ $rule->sender_email }}</td><td>{{ $rule->company?->name ?? 'Brak klienta' }}</td><td>{{ $rule->owner?->name ?? 'Brak prowadzącego' }}</td><td data-sort-value="{{ $rule->hourly_rate_cents }}">{{ number_format($rule->hourly_rate_cents / 100, 2, ',', ' ') }} zł</td><td data-sort-value="{{ $rule->enabled ? 'Aktywna' : 'Wstrzymana' }}"><span class="mail-state {{ $rule->enabled ? 'active' : '' }}">{{ $rule->enabled ? 'Aktywna' : 'Wstrzymana' }}</span></td><td><div class="mail-row-actions"><a class="o-btn" href="{{ route('orders.settings.rule.edit', [$box, $rule]) }}" aria-label="Edytuj regułę dla {{ $rule->sender_email }}">Edytuj</a><form method="POST" action="{{ route('orders.settings.rule.status', [$box, $rule]) }}">@csrf @method('PATCH')<input type="hidden" name="enabled" value="{{ $rule->enabled ? 0 : 1 }}"><button class="o-btn" aria-label="{{ $rule->enabled ? 'Wstrzymaj' : 'Włącz' }} regułę dla {{ $rule->sender_email }}">{{ $rule->enabled ? 'Wstrzymaj' : 'Włącz' }}</button></form></div></td></tr>@endforeach
                    </tbody></table></div>
                    @endif
                    <p class="mail-operation-note">Każdy dokładny adres nadawcy dodaj jako osobną regułę. Odpowiedzi w tym samym wątku trafią do istniejącego zlecenia; nowy wątek utworzy nowe zlecenie do oceny.</p>
                </section>
            </div>
        </div>
        @endif
    @endif
</div>
@endsection
