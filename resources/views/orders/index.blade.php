@extends('layouts.app')
@section('page-title','Sprawy i zadania')
@push('styles')
@include('orders.style')
@endpush
@section('content')
<div class="orders">
<div class="app-search-header"><div><h1>Sprawy i zadania</h1><p class="o-muted">Wybierz sprawę, aby otworzyć jej korespondencję, dokumenty i plan pracy.</p></div><div class="app-search-toolbar">
@include('partials.workspace-view-toggle', ['defaultView' => 'list'])
@if($canCreate)<a class="o-btn primary" href="{{ route('orders.create') }}"><i class="ti ti-plus"></i> Nowe zlecenie</a>@endif
</div></div>
@if(app(\App\Modules\Orders\Services\OrderAccess::class)->configureMailboxes(auth()->user()))<a class="o-btn" href="{{ route('orders.settings') }}#mail-range">Zakres pobierania poczty</a>@endif
@include('orders.navigation') @include('orders.flash')
<form method="GET" class="o-actions o-card"><input type="hidden" name="view" value="{{ request('view','list') }}">
<label>Szukaj<input type="search" name="q" value="{{ request('q') }}" placeholder="Tytuł lub klient"></label>
<label>Status<select name="status"><option value="">Wszystkie</option>@foreach($statuses as $key=>$label)<option value="{{ $key }}" @selected(request('status')===$key)>{{ $label }}</option>@endforeach</select></label>
<button class="o-btn">Filtruj</button>
</form>
@if($orders->isEmpty())<div class="o-card"><h2>Brak zleceń</h2><p class="o-muted">Dodaj klienta i utwórz zlecenie albo skonfiguruj odbieranie poczty od wskazanych nadawców.</p></div>
@elseif(request('view','list')==='list')
<div class="o-card o-scroll"><table class="o-table"><thead><tr>
@foreach(['id'=>'Numer','title'=>'Zlecenie','client'=>'Klient','owner'=>'Prowadzący','status'=>'Status','due_date'=>'Termin'] as $key=>$label)
<th data-sortable="false"><a href="{{ request()->fullUrlWithQuery(['sort'=>$key,'direction'=>request('sort')===$key && request('direction')==='asc'?'desc':'asc','page'=>1]) }}">{{ $label }} @if(request('sort','id')===$key){{ request('direction','desc')==='asc'?'↑':'↓' }}@endif</a></th>
@endforeach
</tr></thead><tbody>@foreach($orders as $order)<tr><td><a href="{{ route('orders.show',$order) }}">{{ $order->number() }}</a></td><td>{{ $order->title }}</td><td>{{ $order->company->name }}</td><td>{{ $order->owner?->name ?? 'Nieprzypisane' }}</td><td>{{ $statuses[$order->status] }}</td><td>{{ $order->due_date?->format('d.m.Y') ?? 'Nie ustalono' }}</td></tr>@endforeach</tbody></table></div>
@else
<div class="o-tiles">@foreach($orders as $order)<a class="o-tile" href="{{ route('orders.show',$order) }}"><div class="o-muted">{{ $order->number() }} · {{ $order->company->name }}</div><h2>{{ $order->title }}</h2><span class="o-badge">{{ $statuses[$order->status] }}</span><p class="o-muted">{{ $order->owner?->name ?? 'Nieprzypisane' }}<br>Termin: {{ $order->due_date?->format('d.m.Y') ?? 'Nie ustalono' }}</p></a>@endforeach</div>
@endif
<div style="margin-top:20px">{{ $orders->links() }}</div>
</div>
@endsection
