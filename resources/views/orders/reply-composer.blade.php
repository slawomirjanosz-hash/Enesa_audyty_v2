<div id="reply-draft" data-reply-composer data-revision="{{ $replyViewRevision }}">
@if($replyDraft)
@php($replySource = $replyDraft['source'])
@php($restoreReply = (int)old('reply_source_id') === $replySource->id)
<section class="case-ai-reply">
    <header><div><p class="case-eyebrow">SZKIC AI · JESZCZE NIEWYSŁANY</p><h3>Gotowa prośba do klienta o uzupełnienie danych</h3></div><i class="ti ti-mail" aria-hidden="true"></i></header>
    <p>Sprawdź przygotowaną odpowiedź. Możesz poprawić jej treść i wysłać ją bezpośrednio stąd.</p>
    <p data-reply-refresh-status class="o-muted" role="status" hidden></p>
    @if($restoreReply && old('reply_draft_revision') !== $replyDraft['revision'])
        <p class="o-notice">Szkic został zaktualizowany. Zachowaliśmy wpisaną przez Ciebie treść — sprawdź ją przed wysłaniem.</p>
    @endif
    <form method="POST" action="{{ route('orders.messages.reply', [$order, $replySource]) }}" class="o-form case-editor" data-no-draft>@csrf
        <input type="hidden" name="send_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
        <input type="hidden" name="reply_source_id" value="{{ $replySource->id }}">
        <input type="hidden" name="reply_draft_revision" value="{{ $replyDraft['revision'] }}">
        <p class="case-recipient"><strong>Do:</strong> {{ $replySource->sender }}<br><strong>Ze skrzynki:</strong> {{ $replySource->mailbox?->email ?? 'Brak podłączonej skrzynki' }}</p>
        <label>Temat<input name="subject" value="{{ $restoreReply ? old('subject') : $replyDraft['subject'] }}" required maxlength="255" @readonly($replyBlocked)></label>
        <label>Treść odpowiedzi — możesz ją poprawić<textarea name="body" rows="9" required maxlength="50000" @readonly($replyBlocked)>{{ $restoreReply ? old('body') : $replyDraft['body'] }}</textarea></label>
        @if($replyBlocked)<p class="o-notice" role="status">{{ $replyBlocked }}</p>@endif
        <div class="case-inline"><button class="o-btn primary" @disabled($replyBlocked)><i class="ti ti-send" aria-hidden="true"></i>Wyślij odpowiedź do klienta</button><span class="o-muted">Kliknięcie zatwierdza wysyłkę tej treści. Dokument nie zostanie dołączony automatycznie.</span></div>
    </form>
</section>
@endif
</div>
