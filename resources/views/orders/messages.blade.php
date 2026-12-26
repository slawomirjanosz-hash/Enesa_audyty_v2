<section id="messages" class="o-card case-messages" aria-labelledby="case-messages-title" data-message-poll="{{ route('orders.messages.updates', $order) }}" data-last-message-id="{{ $order->messages->max('id') ?? 0 }}">
    <div class="case-section-heading"><div><p class="case-eyebrow">ROZMOWA Z KLIENTEM</p><h2 id="case-messages-title">Korespondencja <span class="case-count">{{ $order->messages->count() }}</span></h2><p class="case-section-description">Klient pisze po lewej, kancelaria odpowiada po prawej. Wcześniejszą rozmowę możesz rozwinąć poniżej.</p></div><i class="ti ti-messages case-section-icon" aria-hidden="true"></i></div>
    @include('orders.mail-receive', ['workOrder' => $order])
    <p class="case-section-description" data-mail-sync-status role="status" aria-live="polite">Nowe odpowiedzi pojawią się tutaj bez odświeżania strony.</p>
    @php($threadMessages = $order->messages->sort(fn ($a, $b) => [($b->received_at ?? $b->sent_at ?? $b->created_at)?->timestamp ?? 0, $b->id] <=> [($a->received_at ?? $a->sent_at ?? $a->created_at)?->timestamp ?? 0, $a->id])->values())
    @php($replyState = app(\App\Modules\Orders\Services\MailReplyState::class)->summarize($threadMessages))
    <p class="case-reply-state" data-reply-state data-tone="{{ $replyState['tone'] }}" role="status" aria-live="polite"><span data-reply-label>{{ $replyState['label'] }}</span><a data-reply-link @if($replyState['message_id']) href="#message-{{ $replyState['message_id'] }}" @else hidden @endif>Zobacz odpowiedź</a></p>
    <div class="case-message-list" data-latest-message>
    @forelse($threadMessages->take(1) as $message)
        @include('orders.message-item', ['messageExpanded' => true])
    @empty
        <div class="case-empty"><span><i class="ti ti-mail-opened" aria-hidden="true"></i></span><h3>Korespondencja pojawi się tutaj</h3><p>Wiadomości z podłączonej skrzynki będą dołączane do sprawy. Możesz też zapisać wiadomość ręcznie.</p></div>
    @endforelse
    </div>
    @include('orders.reply-composer', app(\App\Modules\Orders\Services\OrderReplyComposer::class)->viewData(auth()->user(), $order))
    <details class="case-disclosure case-thread-history" data-message-history @if($threadMessages->count() < 2) hidden @endif>
        <summary><span><span class="thread-expand-label">Pokaż wcześniejszą korespondencję</span><span class="thread-collapse-label">Zwiń wcześniejszą korespondencję</span> (<span data-history-count>{{ max(0, $threadMessages->count() - 1) }}</span>)</span><i class="ti ti-chevron-down" aria-hidden="true"></i></summary>
        <div data-message-history-list>
        @foreach($threadMessages->skip(1) as $message)
            @include('orders.message-item', ['messageExpanded' => false])
        @endforeach
        </div>
    </details>
    @if($canManage && !$closed)<details class="case-disclosure case-new-task"><summary><span><i class="ti ti-plus" aria-hidden="true"></i>Dołącz wiadomość ręcznie</span><i class="ti ti-chevron-down" aria-hidden="true"></i></summary><form method="POST" action="{{ route('orders.messages.store', $order) }}" class="o-form case-editor">@csrf
        <div class="o-grid"><label>Nadawca<input type="email" name="sender" required></label><label>Odbiorca<input type="email" name="recipient" required></label></div><label>Temat<input name="subject" maxlength="255" required></label><label>Data otrzymania<input name="received_at" type="datetime-local" value="{{ now()->timezone('Europe/Warsaw')->format('Y-m-d\TH:i') }}" required></label><label>Message-ID (opcjonalnie)<input name="message_id" maxlength="255"></label><label>Treść wiadomości<textarea name="body" rows="8" required></textarea></label><div><button class="o-btn primary">Dołącz wiadomość do sprawy</button></div>
    </form></details>@endif
</section>
