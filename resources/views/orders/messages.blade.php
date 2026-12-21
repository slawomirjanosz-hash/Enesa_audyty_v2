<section id="messages" class="o-card case-messages" aria-labelledby="case-messages-title">
    <div class="case-section-heading"><div><p class="case-eyebrow">ROZMOWA Z KLIENTEM</p><h2 id="case-messages-title">Korespondencja <span class="case-count">{{ $order->messages->count() }}</span></h2><p class="case-section-description">Najnowsze wiadomości są na górze. Przy każdej możesz odpowiedzieć lub poprosić AI o propozycje zadań.</p></div><i class="ti ti-messages case-section-icon" aria-hidden="true"></i></div>
    <div class="case-message-list">
    @forelse($order->messages->sortByDesc('id') as $message)
        @php($outgoing = $message->direction === 'outgoing')
        <article class="case-message {{ $outgoing ? 'case-message-outgoing' : '' }}" id="message-{{ $message->id }}" aria-labelledby="message-title-{{ $message->id }}">
            <header class="case-message-heading"><span class="case-message-avatar"><i class="ti {{ $outgoing ? 'ti-arrow-up-right' : 'ti-arrow-down-left' }}" aria-hidden="true"></i></span><div class="case-message-identity"><div class="case-message-topline"><strong>{{ $message->sender }}</strong><time>{{ ($message->received_at ?? $message->created_at)?->timezone('Europe/Warsaw')->format('d.m.Y · H:i') }}</time></div><p class="case-message-recipient">Do: {{ $message->recipient }}<span class="case-state {{ $outgoing ? 'neutral' : 'teal' }}">{{ $outgoing ? 'Wychodząca' : 'Odebrana' }}</span></p><h3 id="message-title-{{ $message->id }}">{{ $message->subject }}</h3></div></header>
            @if($outgoing)<p class="case-send-state"><i class="ti ti-send" aria-hidden="true"></i>{{ ['queued'=>'Oczekuje na wysyłkę','sending'=>'Trwa wysyłanie — wynik niepotwierdzony','sent'=>'Przekazano do wysyłki','failed'=>'Wysyłka niepotwierdzona — sprawdź folder Wysłane przed ponowieniem'][$message->status] ?? $message->status }}@if($message->sent_at) · {{ $message->sent_at->timezone('Europe/Warsaw')->format('d.m.Y H:i') }}@endif</p>@endif
            <details class="case-message-content" @if($loop->first) open @endif><summary><span>{{ $loop->first ? 'Treść wiadomości' : \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', $message->body), 130) }}</span><i class="ti ti-chevron-down" aria-hidden="true"></i></summary><div class="case-mail-paper o-body">{{ $message->body }}</div></details>
            @include('orders.analysis')
            @if($message->analysis_status === 'done' && !$message->analysis_plan && $message->analysis_summary)<div class="case-message-insight"><i class="ti ti-sparkles" aria-hidden="true"></i><div><strong>{{ $message->analysis_status === 'done' ? 'Co AI rozpoznało w tej wiadomości' : 'Wiadomość wymaga Twojej oceny' }}</strong><p class="o-body">{{ $message->analysis_summary }}</p>@if($message->analysis_status === 'done')<a href="#tasks">Zobacz zadania w planie pracy <i class="ti ti-arrow-up-right" aria-hidden="true"></i></a>@endif</div></div>@endif
            @if($canManage && !$closed && !$outgoing)
                <div class="case-message-actions"><form method="POST" action="{{ route('orders.messages.analyze', [$order, $message]) }}">@csrf<button class="o-btn" @disabled(!$aiAvailable)><i class="ti ti-sparkles" aria-hidden="true"></i>Zaproponuj zadania z tej wiadomości</button></form><p>AI przeanalizuje kontekst zlecenia, wskaże braki, przygotuje maila i zaproponuje kolejne działania do zatwierdzenia. @unless($aiAvailable)Najpierw włącz AI w ustawieniach poczty.@endunless</p></div>
                @if($message->mailbox)
                    <details class="case-disclosure case-message-reply"><summary><span><i class="ti ti-arrow-back-up" aria-hidden="true"></i>Odpowiedz klientowi</span><i class="ti ti-chevron-down" aria-hidden="true"></i></summary>
                        <form method="POST" action="{{ route('orders.messages.reply', [$order, $message]) }}" class="o-form case-editor">@csrf
                            <input type="hidden" name="send_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                            <p class="case-recipient"><strong>Do:</strong> {{ $message->sender }}<br><strong>Ze skrzynki:</strong> {{ $message->mailbox->email }}</p>
                            <label>Temat<input name="subject" maxlength="255" value="{{ str_starts_with(mb_strtolower($message->subject),'re:') ? $message->subject : 'Re: '.$message->subject }}" required></label>
                            <label>Twoja odpowiedź<textarea name="body" required rows="8" placeholder="Napisz odpowiedź do klienta…"></textarea></label>
                            <p class="case-review-note">Wiadomość zostanie wysłana dopiero po kliknięciu przycisku poniżej.</p><div><button class="o-btn primary"><i class="ti ti-send" aria-hidden="true"></i>Wyślij odpowiedź</button></div>
                        </form>
                    </details>
                @endif
                <details class="case-disclosure case-message-move"><summary>Ta wiadomość dotyczy innego zlecenia? <i class="ti ti-chevron-down" aria-hidden="true"></i></summary><form method="POST" action="{{ route('orders.messages.move', [$order, $message]) }}" class="o-form case-editor">@csrf
                    <label>Wybierz zlecenie<select name="target_id" required><option value="">Wybierz z listy…</option>@foreach($moveTargets as $target)<option value="{{ $target->id }}">{{ $target->number() }} · {{ $target->title }}</option>@endforeach</select></label><p class="o-muted">Przeniesiesz tylko wiadomość. Dotychczasowe zadania i dokumenty pozostaną tutaj.</p><div><button class="o-btn">Przenieś wiadomość</button></div>
                </form></details>
            @endif
        </article>
    @empty
        <div class="case-empty"><span><i class="ti ti-mail-opened" aria-hidden="true"></i></span><h3>Korespondencja pojawi się tutaj</h3><p>Wiadomości z podłączonej skrzynki będą dołączane do sprawy. Możesz też zapisać wiadomość ręcznie.</p></div>
    @endforelse
    </div>
    @if($canManage && !$closed)<details class="case-disclosure case-new-task"><summary><span><i class="ti ti-plus" aria-hidden="true"></i>Dołącz wiadomość ręcznie</span><i class="ti ti-chevron-down" aria-hidden="true"></i></summary><form method="POST" action="{{ route('orders.messages.store', $order) }}" class="o-form case-editor">@csrf
        <div class="o-grid"><label>Nadawca<input type="email" name="sender" required></label><label>Odbiorca<input type="email" name="recipient" required></label></div><label>Temat<input name="subject" maxlength="255" required></label><label>Data otrzymania<input name="received_at" type="datetime-local" value="{{ now()->timezone('Europe/Warsaw')->format('Y-m-d\TH:i') }}" required></label><label>Message-ID (opcjonalnie)<input name="message_id" maxlength="255"></label><label>Treść wiadomości<textarea name="body" rows="8" required></textarea></label><div><button class="o-btn primary">Dołącz wiadomość do sprawy</button></div>
    </form></details>@endif
</section>
