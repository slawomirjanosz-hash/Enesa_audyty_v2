@php($draft = $task->draft)
<div class="case-draft-panel" @if($draft && in_array($draft->status, ['queued', 'running'])) data-draft-poll="{{ route('orders.tasks.draft.status', [$order, $task]) }}" @endif>
@if($draft)
    @if(in_array($draft->status, ['queued', 'running']))
        <div class="case-draft-progress" role="status"><span class="case-spinner" aria-hidden="true"></span><div><strong>AI przygotowuje projekt dokumentu</strong><p>Sprawdza dane ze zlecenia i korespondencji. Wynik pojawi się tutaj automatycznie.</p></div></div>
    @elseif(in_array($draft->status, ['ready', 'unsupported']))
        <div class="case-draft-result">
            <div class="case-draft-heading"><span class="case-file-icon"><i class="ti ti-file-type-docx" aria-hidden="true"></i></span><div><p class="case-eyebrow">{{ $draft->status === 'ready' ? 'PROJEKT PRZYGOTOWANY PRZEZ AI · WERSJA '.$draft->version : 'PLAN OBSŁUGI PRZYGOTOWANY PRZEZ AI' }}</p><h4>{{ $draft->title }}</h4></div><span class="case-state {{ count($draft->missing_fields ?? []) ? 'amber' : 'teal' }}">{{ count($draft->missing_fields ?? []) ? 'Uzupełnij dane' : 'Sprawdź projekt' }}</span></div>
            <p class="case-draft-summary">{{ $draft->summary }}</p>
            @if(count($draft->recommended_actions ?? []))<h4>Co zrobić dalej</h4><ol>@foreach($draft->recommended_actions as $action)<li>{{ $action }}</li>@endforeach</ol>@endif
            @if(count($draft->missing_fields ?? []))
                <div class="case-missing"><strong><i class="ti ti-list-check" aria-hidden="true"></i> Do uzupełnienia · {{ count($draft->missing_fields) }}</strong><ul>@foreach($draft->missing_fields as $field)<li>{{ $field }}</li>@endforeach</ul><p>Uzupełnij te informacje przed dalszą pracą; w projekcie dokumentu są oznaczone jako „BRAK DANYCH”.</p></div>
            @endif
            <div class="o-actions">
                @if($draft->generated_document_id)<a class="o-btn primary" href="{{ route('document-engine.show',$draft->generated_document_id) }}">Podgląd PDF, edycja i zatwierdzenie</a>@endif
                @if($draft->document)<a class="o-btn primary" href="{{ route('orders.download', [$order, $draft->document]) }}"><i class="ti ti-download" aria-hidden="true"></i>Pobierz projekt Word</a>@endif
                <span class="case-review-note"><i class="ti ti-user-check" aria-hidden="true"></i>Projekt roboczy — wymaga Twojej weryfikacji</span>
            </div>
            @if($draft->content)<details class="case-disclosure case-preview"><summary>Przeczytaj projekt bez pobierania <i class="ti ti-chevron-down" aria-hidden="true"></i></summary><div class="case-document-preview o-body">{{ $draft->content }}</div></details>@endif
            @php($source = $draft->sourceMessage)
            @if($draft->email_body && $source && $source->legal_order_id === $order->id && $source->mailbox && $canManage && !$closed)
                <details class="case-disclosure case-reply-draft"><summary><span><i class="ti ti-mail" aria-hidden="true"></i> Gotowy mail z prośbą o brakujące dane</span><i class="ti ti-chevron-down" aria-hidden="true"></i></summary>
                    <form method="POST" action="{{ route('orders.messages.reply', [$order, $source]) }}" class="o-form case-editor">@csrf
                        <input type="hidden" name="send_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                        <p class="case-recipient"><strong>Do:</strong> {{ $source->sender }}<br><strong>Ze skrzynki:</strong> {{ $source->mailbox->email }}</p>
                        <label>Temat<input name="subject" value="{{ $draft->email_subject }}" required maxlength="255"></label>
                        <label>Treść maila — możesz ją poprawić<textarea name="body" required rows="9">{{ $draft->email_body }}</textarea></label>
                        <p class="case-review-note">Szkic nie został wysłany. Sprawdź treść przed wysłaniem. Załącznik nie zostanie dodany automatycznie.</p>
                        <div><button class="o-btn primary"><i class="ti ti-send" aria-hidden="true"></i>Wyślij prośbę o uzupełnienie</button></div>
                    </form>
                </details>
            @elseif($draft->email_body)
                <details class="case-disclosure"><summary>Przeczytaj szkic prośby o dane <i class="ti ti-chevron-down" aria-hidden="true"></i></summary><p class="o-body">{{ $draft->email_body }}</p><p class="o-muted">Wysyłka wymaga prowadzącego i wiadomości źródłowej z podłączonej skrzynki.</p></details>
            @endif
            @if(!$closed && $canPrepare && $aiAvailable && !in_array($task->status, ['completed', 'cancelled']))
                <details class="case-disclosure case-regenerate"><summary>Masz nowe dane? <i class="ti ti-chevron-down" aria-hidden="true"></i></summary><p class="o-muted">Uzupełnij opis zadania lub dołącz nową wiadomość do zlecenia. AI przygotuje kolejną wersję; poprzedni plik pozostanie w dokumentach.</p><form method="POST" action="{{ route('orders.tasks.draft', [$order, $task]) }}">@csrf<input type="hidden" name="regenerate" value="1"><button class="o-btn">Przygotuj kolejną wersję</button></form></details>
            @endif
        </div>
    @else
        <div class="case-ai-unavailable" role="status"><i class="ti ti-info-circle" aria-hidden="true"></i><div><strong>{{ $draft->status === 'unsupported' ? 'Plan obsługi zadania' : 'Projekt nie został przygotowany' }}</strong><p>{{ $draft->summary }}</p></div></div>
    @endif
@endif
@if(!$closed && $canPrepare && !in_array($task->status, ['completed', 'cancelled']) && (!$draft || $draft->status === 'failed'))
    <div class="case-ai-action"><div><strong><i class="ti ti-sparkles" aria-hidden="true"></i> Przygotuj kolejne działanie z AI</strong><p>Plan działania, brakujące informacje i gotowy mail do klienta. Jeżeli potrzebny jest dokument — również projekt Word.</p></div>
        <form method="POST" action="{{ route('orders.tasks.draft', [$order, $task]) }}">@csrf<button class="o-btn" @disabled(!$aiAvailable)>{{ $draft ? 'Spróbuj ponownie' : 'Przeanalizuj zadanie z AI' }}<i class="ti ti-arrow-up-right" aria-hidden="true"></i></button></form>
        @unless($aiAvailable)<p class="case-ai-setup">Przygotowanie projektu wymaga włączonego AI w ustawieniach poczty.</p>@endunless
    </div>
@endif
</div>
