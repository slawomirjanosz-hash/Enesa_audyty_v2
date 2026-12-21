<section id="messages" class="o-card case-messages" aria-labelledby="case-messages-title" data-message-poll="{{ route('orders.messages.updates', $order) }}" data-last-message-id="{{ $order->messages->max('id') ?? 0 }}">
    <div class="case-section-heading"><div><p class="case-eyebrow">ROZMOWA Z KLIENTEM</p><h2 id="case-messages-title">Korespondencja <span class="case-count">{{ $order->messages->count() }}</span></h2><p class="case-section-description">Najnowsze wiadomości są na górze. Przy każdej możesz odpowiedzieć lub poprosić AI o propozycje zadań.</p></div><i class="ti ti-messages case-section-icon" aria-hidden="true"></i></div>
    <p class="case-section-description" data-mail-sync-status role="status" aria-live="polite">Odbiór automatyczny: skrzynka jest sprawdzana co minutę. Nowe odpowiedzi pojawią się tutaj bez odświeżania strony.</p>
    <div class="case-message-list">
    @forelse($order->messages->sortByDesc('id') as $message)
        @include('orders.message-item')
    @empty
        <div class="case-empty"><span><i class="ti ti-mail-opened" aria-hidden="true"></i></span><h3>Korespondencja pojawi się tutaj</h3><p>Wiadomości z podłączonej skrzynki będą dołączane do sprawy. Możesz też zapisać wiadomość ręcznie.</p></div>
    @endforelse
    </div>
    @if($canManage && !$closed)<details class="case-disclosure case-new-task"><summary><span><i class="ti ti-plus" aria-hidden="true"></i>Dołącz wiadomość ręcznie</span><i class="ti ti-chevron-down" aria-hidden="true"></i></summary><form method="POST" action="{{ route('orders.messages.store', $order) }}" class="o-form case-editor">@csrf
        <div class="o-grid"><label>Nadawca<input type="email" name="sender" required></label><label>Odbiorca<input type="email" name="recipient" required></label></div><label>Temat<input name="subject" maxlength="255" required></label><label>Data otrzymania<input name="received_at" type="datetime-local" value="{{ now()->timezone('Europe/Warsaw')->format('Y-m-d\TH:i') }}" required></label><label>Message-ID (opcjonalnie)<input name="message_id" maxlength="255"></label><label>Treść wiadomości<textarea name="body" rows="8" required></textarea></label><div><button class="o-btn primary">Dołącz wiadomość do sprawy</button></div>
    </form></details>@endif
</section>
