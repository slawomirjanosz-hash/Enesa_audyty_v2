<div class="o-tabs">
<a href="{{ route('orders.home') }}">Asystent kancelarii</a>
<a href="{{ route('orders.index') }}">Zlecenia</a><a href="{{ route('orders.mine') }}">Moje zadania</a><a href="{{ route('orders.clients') }}">Klienci</a>
@if(app(\App\Modules\Orders\Services\OrderAccess::class)->allowed(auth()->user(),'orders.settings'))<a href="{{ route('orders.settings') }}" @if(request()->routeIs('orders.settings*')) aria-current="page" @endif>Ustawienia poczty</a>@endif
</div>
