@extends('layouts.app')
@section('page-title','Dashboard')
@push('styles')
@include('orders.style')
@endpush
@section('content')
<div class="orders"><div class="app-search-header"><div><h1>Dashboard kancelarii</h1><p class="o-muted">Zlecenia i terminy dostępne dla Ciebie.</p></div><a class="o-btn primary" href="{{ route('orders.index') }}">Otwórz zlecenia</a></div>
<div class="o-stats">@foreach($counts as $label=>$value)<div class="o-card">{{ $label }}<strong>{{ $value }}</strong></div>@endforeach</div>
@include('orders.navigation')
<div class="o-card"><h2>Najbliższe terminy</h2>@forelse($orders as $order)<div class="o-item"><a href="{{ route('orders.show',$order) }}">{{ $order->number() }} · {{ $order->title }}</a><p class="o-muted">{{ $order->company->name }} · {{ $order->owner?->name }} · {{ $order->due_date?->format('d.m.Y') ?? 'Termin nieustalony' }}</p></div>@empty<p class="o-muted">Nie ma aktywnych zleceń.</p>@endforelse</div>
</div>
@endsection
