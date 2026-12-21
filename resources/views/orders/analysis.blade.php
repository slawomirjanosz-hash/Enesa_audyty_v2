@php($plan = $message->analysis_plan)
<div class="case-analysis-panel" @if($message->analysis_status === 'pending') data-analysis-poll="{{ route('orders.messages.analysis.status', [$order, $message]) }}" @endif>
@if($message->analysis_status === 'pending')<div class="case-draft-progress" role="status"><span class="case-spinner" aria-hidden="true"></span><div><strong>AI analizuje zlecenie</strong><p>Przygotowuje ocenę braków i propozycje kolejnych kroków. Wynik pojawi się tutaj automatycznie.</p></div></div>@endif
@if($message->analysis_status === 'manual')<p class="o-notice">{{ $message->analysis_summary }}</p>@endif
@if($plan)
<div class="case-draft-result">
    <p class="case-eyebrow">ANALIZA ZLECENIA I PLAN DZIAŁANIA</p>
    <p class="o-body">{{ $message->analysis_summary }}</p>
    @if(count($plan['missing_fields'] ?? []))<div class="case-missing"><strong>Co trzeba uzupełnić</strong><ul>@foreach($plan['missing_fields'] as $field)<li>{{ $field }}</li>@endforeach</ul></div>@endif
    @if(count($plan['next_steps'] ?? []))<h4>Zalecane kolejne kroki</h4><ol>@foreach($plan['next_steps'] as $step)<li><strong>{{ $step['action'] }}</strong><p class="o-body">{{ $step['reason'] }}</p></li>@endforeach</ol>@endif
    @if(count($plan['warnings'] ?? []))<details class="case-disclosure"><summary>Zakres analizy i rzeczy do sprawdzenia</summary><ul>@foreach($plan['warnings'] as $warning)<li>{{ $warning }}</li>@endforeach</ul></details>@endif
    @if(!empty($plan['email_body']))
        <details open class="case-disclosure case-reply-draft"><summary>Gotowy mail do klienta — prośba o uzupełnienie</summary>
        @if($canManage && !$closed && $message->mailbox && $message->analysis_status === 'done')
            <form method="POST" action="{{ route('orders.messages.reply', [$order, $message]) }}" class="o-form case-editor" data-no-draft>@csrf
                <input type="hidden" name="send_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <p class="case-recipient"><strong>Do:</strong> {{ $message->sender }}<br><strong>Ze skrzynki:</strong> {{ $message->mailbox->email }}</p>
                <label>Temat<input name="subject" value="{{ $plan['email_subject'] }}" required maxlength="255"></label>
                <label>Treść maila — sprawdź i popraw<textarea name="body" required maxlength="50000" rows="10">{{ $plan['email_body'] }}</textarea></label>
                <p class="case-review-note">Szkic nie został wysłany. Wysyłka nastąpi dopiero po Twoim zatwierdzeniu.</p>
                <div><button class="o-btn primary" type="submit"><i class="ti ti-send" aria-hidden="true"></i>Wyślij prośbę do klienta</button></div>
            </form>
        @else
            <p class="o-body">{{ $plan['email_body'] }}</p><p class="o-muted">To szkic. Wysyłka wymaga aktualnej analizy, otwartego zlecenia i dostępu prowadzącego do podłączonej skrzynki.</p>
        @endif
        </details>
    @endif
</div>
@endif

</div>
