@extends('layouts.app')
@section('page-title','Klienci')
@push('styles')
@include('orders.style')
@endpush
@section('content')
<div class="orders"><h1>Klienci</h1>@include('orders.navigation') @include('orders.flash')
@if($canManage)<details class="o-card"><summary>Dodaj klienta</summary><form method="POST" action="{{ route('orders.clients.store') }}" class="o-form">@csrf
<label>Nazwa firmy lub imię i nazwisko<input name="name" required maxlength="255" value="{{ old('name') }}"></label>
<div class="o-grid"><label>E-mail<input type="email" name="email" value="{{ old('email') }}"></label><label>Telefon<input name="phone" maxlength="30" value="{{ old('phone') }}"></label></div>
<label>Adres<input name="address" maxlength="255" value="{{ old('address') }}"></label><label>Opis klienta<textarea name="notes">{{ old('notes') }}</textarea></label><button class="o-btn primary">Dodaj klienta</button>
</form></details>@endif
<div class="o-card o-scroll"><table class="o-table"><thead><tr><th>Klient</th><th>E-mail</th><th>Telefon</th><th>Adres</th><th>Opis</th></tr></thead><tbody>@forelse($companies as $company)<tr><td><a href="{{ route('orders.clients.show', $company) }}">{{ $company->name }}</a></td><td>{{ $company->email }}</td><td>{{ $company->phone }}</td><td>{{ $company->address }}</td><td>{{ $company->notes }}</td></tr>@empty<tr><td colspan="5">Brak dostępnych klientów.</td></tr>@endforelse</tbody></table></div>
</div>
@endsection
