@php
    $source = app(\App\Modules\Orders\Services\OrderReplyComposer::class)->latestIncoming($order);
    $plan = $source?->analysis_plan ?? [];
    $draft = $order->caseDraft;
    $firmTemplates = app(\App\Modules\Orders\Services\OrderTemplateDrafts::class)->available();
    $pending = $source?->analysis_status === 'pending' || in_array($draft?->status, ['queued', 'running'], true);
    $replyDraft = app(\App\Modules\Orders\Services\OrderReplyComposer::class)->forOrder($order);
    $revision = implode('|', [$source?->id, $source?->analysis_status, $source?->updated_at?->timestamp, $draft?->status, $draft?->version, $draft?->updated_at?->timestamp]);
@endphp
<section class="o-card case-assistant-panel" id="assistant" data-case-poll="{{ route('orders.assistant.status', $order) }}" data-revision="{{ $revision }}">
    <div class="case-inline"><h2>Najbliższe działanie w sprawie</h2><span data-case-state class="o-muted">{{ $pending ? 'AI pracuje…' : '' }}</span>
    @if($canManage && !$closed)
        @if($source)<form method="POST" action="{{ route('orders.messages.analyze', [$order, $source]) }}">@csrf<button class="o-btn" @disabled(!$aiAvailable)>Przeanalizuj zlecenie</button></form>@endif
        <form method="POST" action="{{ route('orders.case-draft.store', $order) }}">@csrf<input type="hidden" name="regenerate" value="1">@if($firmTemplates->isNotEmpty())<label class="o-muted" style="display:inline-flex;align-items:center;gap:6px;margin-right:6px">Wzór<select name="template_version_id" aria-label="Szablon dokumentu"><option value="">Dobierz do sprawy</option>@foreach($firmTemplates as $firmTemplate)<option value="{{ $firmTemplate->versions->first()->id }}">{{ $firmTemplate->name }}</option>@endforeach</select></label>@endif<button class="o-btn primary" @disabled(!$aiAvailable || $pending)>{{ $draft?->document_id ? 'Przygotuj nową wersję dokumentu' : 'Przygotuj dokument' }}</button></form>
    @endif
    @can('document-templates.manage')<a class="o-btn" href="{{ route('document-engine.templates') }}">Wzory kancelarii</a>@endcan</div>
    @if($source?->analysis_summary)<p class="o-body case-short-summary">{{ $source->analysis_summary }}</p>@elseif(!$pending)<p class="o-muted">AI przygotuje dokument albo jedną prośbę o istotne brakujące dane. Nie tworzy dodatkowych zadań.</p>@endif
    @if(count($plan['next_steps'] ?? []))<ol class="case-suggestions">@foreach(array_slice($plan['next_steps'], 0, 5) as $step)<li><span title="{{ $step['reason'] }}">{{ $step['action'] }}</span></li>@endforeach</ol>@endif
    @if($draft?->status === 'ready')<div class="case-inline"><strong>{{ $draft->title }}</strong>@if($draft->generated_document_id)<a class="o-btn primary" href="{{ route('document-engine.show',$draft->generated_document_id) }}">Sprawdź dokument i PDF</a>@elseif($draft->document)<a class="o-btn" href="{{ route('orders.download', [$order, $draft->document]) }}">Pobierz Word · wersja {{ $draft->version }}</a>@endif<details><summary>Przeczytaj treść</summary><div class="o-body case-document-preview">{{ $draft->content }}</div></details></div>
    @elseif($draft?->status === 'failed')<p class="o-muted">Nie udało się przygotować dokumentu. Możesz ponowić próbę przyciskiem powyżej.</p>@elseif($draft?->status === 'unsupported')<p class="o-muted">{{ $draft->summary }}</p>@endif
    @if($replyDraft)
    <div class="case-clarification case-inline"><div><strong>Gotowa odpowiedź czeka w Korespondencji</strong><p class="o-muted">Sprawdź treść i wyślij ją do klienta.</p></div><a class="o-btn primary" data-open-reply href="{{ route('orders.show',[$order,'tab'=>'messages']).'#reply-draft' }}">Przejdź do gotowej odpowiedzi</a></div>
    @endif
    @if(count($plan['warnings'] ?? []))<details class="case-small-details"><summary>Uwagi do sprawdzenia</summary><ul>@foreach($plan['warnings'] as $warning)<li>{{ $warning }}</li>@endforeach</ul></details>@endif
</section>
