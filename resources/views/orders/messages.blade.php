<section id="messages" class="o-card"><h2>Korespondencja</h2>
@forelse($order->messages->sortBy('id') as $message)
<div class="o-item"><h3>{{ $message->subject }}</h3><p class="o-muted"><strong>Od:</strong> {{ $message->sender }}<br><strong>Do:</strong> {{ $message->recipient }}<br>
{{ $message->received_at?->timezone('Europe/Warsaw')->format('d.m.Y H:i') }}
@if($message->direction==='outgoing')<br>Status: {{ ['queued'=>'Oczekuje na wysyłkę','sending'=>'Wysyłanie — wynik niepotwierdzony','sent'=>'Przyjęta przez SMTP','failed'=>'Błąd — nie potwierdzono wysyłki'][$message->status] ?? $message->status }} @if($message->sent_at) · {{ $message->sent_at->timezone('Europe/Warsaw')->format('d.m.Y H:i') }}@endif @endif</p>
<details open><summary>Treść wiadomości</summary><div class="o-body">{{ $message->body }}</div></details>
@if($message->analysis_summary)<p class="o-notice">{{ $message->analysis_summary }}</p>@endif
@if($canManage && !$closed && $message->direction==='incoming')
<div class="o-actions"><form method="POST" action="{{ route('orders.messages.analyze',[$order,$message]) }}">@csrf<button class="o-btn">Analizuj przez AI</button></form></div>
<details><summary>Przypisz do innego zlecenia</summary><form method="POST" action="{{ route('orders.messages.move',[$order,$message]) }}" class="o-form">@csrf
<label>Numer ID docelowego zlecenia<input type="number" name="target_id" min="1" required></label><p class="o-muted">Przenoszona jest wiadomość. Zadania i dokumenty pozostają w obecnym zleceniu.</p><button class="o-btn">Zmień przypisanie</button></form></details>
@if($message->mailbox_id && !$closed)
<details><summary>Przygotuj odpowiedź</summary><form method="POST" action="{{ route('orders.messages.reply',[$order,$message]) }}" class="o-form">@csrf
<input type="hidden" name="send_token" value="{{ (string)\Illuminate\Support\Str::uuid() }}">
<p><strong>Nadawca:</strong> {{ $message->mailbox->email }}<br><strong>Odbiorca:</strong> {{ $message->sender }}</p>
<label>Temat<input name="subject" maxlength="255" value="{{ str_starts_with(mb_strtolower($message->subject),'re:')?$message->subject:'Re: '.$message->subject }}" required></label>
<label>Treść odpowiedzi<textarea name="body" required rows="8"></textarea></label>
<p class="o-muted">Sprawdź treść i adresy. Kliknięcie „Wyślij” zatwierdza wysłanie ze wskazanej skrzynki firmowej.</p><button class="o-btn primary">Wyślij</button>
</form></details>
@endif
@endif
</div>
@empty<p class="o-muted">Nie dołączono jeszcze korespondencji.</p>@endforelse
@if($canManage && !$closed)<details><summary>Dołącz wiadomość ręcznie</summary><form method="POST" action="{{ route('orders.messages.store',$order) }}" class="o-form">@csrf
<div class="o-grid"><label>Nadawca<input type="email" name="sender" required></label><label>Odbiorca<input type="email" name="recipient" required></label></div>
<label>Temat<input name="subject" maxlength="255" required></label><label>Data otrzymania<input name="received_at" type="datetime-local" value="{{ now()->timezone('Europe/Warsaw')->format('Y-m-d\TH:i') }}" required></label>
<label>Message-ID (opcjonalnie)<input name="message_id" maxlength="255"></label><label>Oryginalna treść<textarea name="body" rows="8" required></textarea></label><button class="o-btn primary">Zapisz wiadomość</button></form></details>@endif
</section>
