        @php($outgoing = $message->direction === 'outgoing')
        @php($messageExpanded = $messageExpanded ?? $loop->first)
        @php($conversationText = $message->conversation_text)
        <article class="case-message {{ $outgoing ? 'case-message-outgoing' : 'case-message-incoming' }}" id="message-{{ $message->id }}" data-message-id="{{ $message->id }}" data-message-direction="{{ $outgoing ? 'outgoing' : 'incoming' }}" data-delivery-confirmed="{{ $outgoing && $message->status === 'sent' && $message->sent_at ? '1' : '0' }}" data-send-status="{{ $outgoing ? $message->status : 'received' }}" data-message-date="{{ ($message->received_at ?? $message->sent_at ?? $message->created_at)?->timestamp ?? 0 }}" aria-labelledby="message-title-{{ $message->id }}">
            <header class="case-message-heading case-conversation-heading"><span class="case-message-avatar"><i class="ti {{ $outgoing ? 'ti-arrow-up-right' : 'ti-arrow-down-left' }}" aria-hidden="true"></i></span><div class="case-message-identity"><div class="case-message-topline"><span class="case-message-direction">{{ $outgoing ? 'Do klienta' : 'Od klienta' }}</span><strong id="message-title-{{ $message->id }}">{{ $outgoing ? 'Kancelaria' : $message->sender }}</strong><time>{{ ($message->received_at ?? $message->sent_at ?? $message->created_at)?->timezone('Europe/Warsaw')->format('d.m.Y · H:i') }}</time></div></div></header>
            @if($outgoing)<p class="case-send-state" data-send-state>{{ app(\App\Modules\Orders\Services\MailReplyState::class)->deliveryLabel($message) }}</p>@endif
            <details class="case-message-content" data-message-body @if($messageExpanded) open @endif><summary><span class="case-message-preview">{{ $messageExpanded ? 'Wiadomość' : \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', $conversationText ?: 'Brak nowej treści'), 130) }}</span><span class="case-message-open-label">Wiadomość</span><i class="ti ti-chevron-down" aria-hidden="true"></i></summary><div class="case-mail-paper o-body" data-conversation-text>{{ $conversationText ?: 'Brak nowej treści poza stopką lub cytowaną korespondencją. Rozwiń pełną wiadomość poniżej.' }}</div></details>
            <details class="case-disclosure case-message-original" data-message-original><summary>Pełna treść i dane wiadomości</summary>
                <dl class="case-original-metadata"><dt>Od</dt><dd>{{ $message->sender }}</dd><dt>Do</dt><dd>{{ $message->recipient }}</dd><dt>Temat</dt><dd>{{ $message->subject }}</dd></dl>
                <div class="case-mail-paper o-body" data-original-text>{{ $message->body }}</div>
            @if(filled($message->mail_content['html'] ?? null) && filled($message->mail_content['text'] ?? null))
                @php($alternative = app(\App\Modules\Orders\Services\MailContent::class)->body(null, $message->mail_content['html']))
                @if(preg_replace('/\s+/u',' ',trim($alternative)) !== preg_replace('/\s+/u',' ',trim($message->body)))
                    <details class="case-disclosure"><summary>Wersja HTML tej wiadomości — odczyt tekstowy</summary><p class="o-muted">Nadawca dołączył również wersję HTML. Poniżej jej treść bez zewnętrznych obrazów i kodu strony.</p><div class="case-mail-paper o-body">{{ $alternative }}</div></details>
                @endif
            @endif
            </details>
            @if($canManage && !$closed && !$outgoing)
                @if($message->mailbox)
                    <details class="case-disclosure case-message-reply"><summary><span><i class="ti ti-arrow-back-up" aria-hidden="true"></i>Odpowiedz klientowi</span><i class="ti ti-chevron-down" aria-hidden="true"></i></summary>
                        <form method="POST" action="{{ route('orders.messages.reply', [$order, $message]) }}" class="o-form case-editor">@csrf
                            <input type="hidden" name="send_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                            @include('orders.document-attachments')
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
