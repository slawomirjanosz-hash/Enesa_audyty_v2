<div class="o-tabs">
<a href="{{ route('orders.home') }}">Asystent kancelarii</a>
<a href="{{ route('orders.index') }}">Zlecenia</a><a href="{{ route('orders.mine') }}">Moje zadania</a><a href="{{ route('orders.clients') }}">Klienci</a>
@if(app(\App\Modules\Orders\Services\OrderAccess::class)->manageMailRules(auth()->user()))<a href="{{ route('orders.rules.index') }}" @if(request()->routeIs('orders.rules.*')) aria-current="page" @endif>Reguły poczty</a>@endif
@if(app(\App\Modules\Orders\Services\OrderAccess::class)->configureMailboxes(auth()->user()))<a href="{{ route('orders.settings') }}" @if(request()->routeIs('orders.settings*')) aria-current="page" @endif>Połączenia pocztowe</a>@endif
</div>
