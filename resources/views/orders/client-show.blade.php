@extends('layouts.app')
@section('page-title', 'Klient')
@push('styles')
@include('orders.style')
@include('orders.settings-style')
@endpush
@section('content')
<div class="orders">
    <div class="app-search-header"><div><a class="o-muted" href="{{ route('orders.clients') }}">Wszyscy klienci</a><h1>{{ $company->name }}</h1></div>@if($canManageRules)<a class="o-btn primary" href="{{ route('orders.rules.create', ['company_id'=>$company->id, 'return_to'=>'client']) }}"><i class="ti ti-plus" aria-hidden="true"></i> Dodaj regułę dla tego klienta</a>@endif</div>
    @include('orders.navigation') @include('orders.flash')
    <section class="o-card"><h2>Dane klienta</h2><div class="o-grid"><div><strong>E-mail</strong><p>{{ $company->email ?: '—' }}</p></div><div><strong>Telefon</strong><p>{{ $company->phone ?: '—' }}</p></div><div><strong>Adres</strong><p>{{ $company->address ?: '—' }}</p></div><div><strong>NIP</strong><p>{{ $company->nip ?: '—' }}</p></div></div>@if($company->notes)<h3 style="margin-top:12px">Opis klienta</h3><div class="o-body">{{ $company->notes }}</div>@endif</section>
    @if($canManageRules)<section class="o-card" id="mail-rules"><div class="mail-section-head"><div><h2>Reguły poczty</h2><p class="o-muted">Adresy nadawców i skrzynki przypisane do tego klienta.</p></div><a class="o-btn" href="{{ route('orders.rules.index', ['company_id'=>$company->id]) }}">Otwórz na liście reguł</a></div>
        @include('orders.rules-table', ['ruleItems'=>$rules, 'hideClient'=>true, 'serverSort'=>false, 'returnTo'=>'client'])
    </section>@endif
</div>
@endsection
