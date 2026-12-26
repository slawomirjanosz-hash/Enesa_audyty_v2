@php($receive = app(\App\Modules\Orders\Services\OrderWorkStatus::class)->receiveState(auth()->user(), $workOrder ?? null))
<div class="order-mail-toolbar">
    <form method="POST" action="{{ isset($workOrder) ? route('orders.case.mail.receive', $workOrder) : route('orders.mail.receive') }}" data-mail-receive data-no-draft>@csrf
        <button type="submit" class="o-btn de-btn primary" data-mail-receive-button data-receiving="{{ $receive['busy'] ? '1' : '0' }}" @disabled(!$receive['allowed'] || $receive['busy']) aria-busy="{{ $receive['busy'] ? 'true' : 'false' }}"><span class="order-work-spinner" data-mail-receive-spinner aria-hidden="true" @if(!$receive['busy']) hidden @endif></span><i class="ti ti-download" aria-hidden="true"></i><span>Odbierz pocztę</span></button>
    </form>
    <div><p data-mail-receive-status role="status" aria-live="polite">{{ $receive['reason'] ?? $receive['label'] }}</p><small>Pobieranie zachowuje ustawione daty i reguły nadawców.</small></div>
</div>
