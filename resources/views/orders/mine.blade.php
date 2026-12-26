@extends('layouts.app')
@section('page-title','Moje zadania')
@push('styles')
@include('orders.style')
@endpush
@section('content')
<div class="orders"><h1>Moje zadania</h1>@include('orders.navigation') @include('orders.flash')
<div class="o-card o-scroll"><table class="o-table"><thead><tr><th>Zadanie</th><th>Zlecenie</th><th>Klient</th><th>Status</th><th>Termin planowany</th><th>Wykonano</th></tr></thead><tbody>
@forelse($tasks as $task)<tr><td><a href="{{ route('orders.show',$task->order) }}#task-{{ $task->id }}">{{ $task->title }}</a></td><td>{{ $task->order->number() }}</td><td>{{ $task->order->company->name }}</td><td>{{ \App\Modules\Orders\Models\OrderTask::STATUSES[$task->status] }}</td><td data-sort-value="{{ $task->due_date?->format('Y-m-d') }}">{{ $task->due_date?->format('d.m.Y') ?? 'Nie ustalono' }}</td><td data-sort-value="{{ $task->completed_at?->timestamp }}">{{ $task->completed_at?->timezone('Europe/Warsaw')->format('d.m.Y H:i') ?? '—' }}</td></tr>
@empty<tr><td colspan="6">Nie masz jeszcze przypisanych zadań.</td></tr>@endforelse
</tbody></table></div></div>
@endsection
