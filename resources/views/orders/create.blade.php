@extends('layouts.app')
@section('page-title','Nowe zlecenie')
@push('styles')
@include('orders.style')
@endpush
@section('content')
<div class="orders"><h1>Nowe zlecenie</h1>@include('orders.navigation') @include('orders.flash')
<form class="o-card o-form" method="POST" action="{{ route('orders.store') }}">@csrf
<label>Klient<select name="company_id" required><option value="">Wybierz klienta</option>@foreach($companies as $company)<option value="{{ $company->id }}" @selected(old('company_id')==$company->id)>{{ $company->name }}</option>@endforeach</select></label>
<a href="{{ route('orders.clients') }}">Dodaj klienta</a>
<label>Tytuł zlecenia<input name="title" value="{{ old('title') }}" maxlength="255" required></label>
<label>Opis<textarea name="description">{{ old('description') }}</textarea></label>
<div class="o-grid"><label>Prowadzący<select name="owner_id" required>@foreach($workers as $worker)<option value="{{ $worker->id }}" @selected(old('owner_id',auth()->id())==$worker->id)>{{ $worker->name }}</option>@endforeach</select></label>
<label>Termin planowany<input type="date" name="due_date" value="{{ old('due_date') }}"></label></div>
@if(app(\App\Modules\Orders\Services\OrderAccess::class)->allowed(auth()->user(),'orders.billing'))<label>Stawka godzinowa netto (PLN)<input name="hourly_rate" inputmode="decimal" value="{{ old('hourly_rate','0.00') }}"></label>@endif
<button class="o-btn primary">Utwórz zlecenie</button>
</form></div>
@endsection
