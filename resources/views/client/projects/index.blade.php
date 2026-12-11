@extends('layouts.client')
@section('title', 'Projekty')
@section('page-title', 'Projekty')
@section('content')
@include('client.projects.styles')
<div class="client-projects">
    <div class="app-search-header"><h1>Projekty</h1><div class="app-search-toolbar">@include('partials.list-search', ['serverSearch'=>true, 'searchPlaceholder'=>'Szukaj: numer lub nazwa projektu…'])</div></div>
    <p class="description">Projekty Twojej firmy, do których administrator przydzielił Ci dostęp. Dostęp obejmuje wyłącznie podgląd harmonogramu.</p>
    <div class="card"><div class="table-wrap">
    <table data-server-sort="number,name,start,end" aria-label="Projekty klienta"><thead><tr><th>Numer</th><th>Nazwa projektu</th><th>Początek</th><th>Koniec</th><th data-sortable="false">Akcje</th></tr></thead><tbody>
    @forelse($projects as $project)
    <tr><td>{{ $project->number }}</td><td><strong>{{ $project->name }}</strong></td><td data-sort-value="{{ $project->start_date?->format('Y-m-d') }}">{{ $project->start_date?->format('d.m.Y') ?? '—' }}</td><td data-sort-value="{{ $project->end_date?->format('Y-m-d') }}">{{ $project->end_date?->format('d.m.Y') ?? '—' }}</td><td><a class="btn-secondary" title="Podgląd harmonogramu" href="{{ route('client.projects.show', $project) }}"><i class="ti ti-calendar" aria-hidden="true"></i> Harmonogram</a></td></tr>
    @empty<tr><td colspan="5" class="empty">Brak przydzielonych projektów. Poproś administratora o przypisanie do projektu swojej firmy.</td></tr>@endforelse
    </tbody></table></div><div class="pagination-wrap">{{ $projects->links() }}</div></div>
</div>
@endsection
