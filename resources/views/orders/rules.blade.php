@extends('layouts.app')
@section('page-title', 'Reguły poczty')
@push('styles')
@include('orders.style')
@include('orders.settings-style')
@endpush
@section('content')
<div class="orders">
    <div class="app-search-header"><div><h1>Reguły poczty</h1><p class="o-muted">Wskaż, od kogo odbierać wiadomości, do którego klienta je przypisywać i komu powierzyć obsługę.</p></div><a class="o-btn primary" href="{{ route('orders.rules.create') }}"><i class="ti ti-plus" aria-hidden="true"></i> Dodaj regułę</a></div>
    @include('orders.navigation') @include('orders.flash')
    <form method="GET" class="o-actions o-card">
        <input type="hidden" name="sort" value="{{ request('sort', 'client') }}"><input type="hidden" name="direction" value="{{ request('direction', 'asc') }}">
        @if(request()->filled('company_id'))<input type="hidden" name="company_id" value="{{ request('company_id') }}">@endif
        <label>Szukaj<input type="search" name="q" value="{{ request('q') }}" placeholder="Klient lub adres e-mail"></label>
        <label>Skrzynka<select name="mailbox_id"><option value="">Wszystkie skrzynki</option>@foreach($mailboxes as $mailbox)<option value="{{ $mailbox->id }}" @selected((string) request('mailbox_id') === (string) $mailbox->id)>{{ $mailbox->email }}</option>@endforeach</select></label>
        <label>Status<select name="status"><option value="">Wszystkie</option><option value="active" @selected(request('status') === 'active')>Aktywne</option><option value="paused" @selected(request('status') === 'paused')>Wstrzymane</option></select></label>
        <button class="o-btn">Filtruj</button><a class="o-btn" href="{{ route('orders.rules.index') }}">Wyczyść</a>
    </form>
    <section class="o-card"><h2>Reguły nadawców <span class="o-muted">({{ $rules->total() }})</span></h2>
        @include('orders.rules-table', ['ruleItems' => $rules, 'serverSort' => true, 'returnTo' => 'rules'])
        <p class="o-muted" style="margin-top:12px">Każdy dokładny adres nadawcy dodaj jako osobną regułę. Odbiór obejmuje aktywne reguły, włączone skrzynki i zakres dat ustawiony przez superadmina.</p>
        {{ $rules->links() }}
    </section>
</div>
@endsection
