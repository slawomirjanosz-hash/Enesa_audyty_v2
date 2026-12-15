@extends('layouts.client')
@section('title', 'Moja tablica')
@section('page-title', 'Moja tablica')
@section('content')
@include('client.projects.styles')
<div class="client-projects">
    <div class="app-search-header"><h1>Moja tablica</h1><div class="app-search-toolbar">@include('partials.list-search', ['serverSearch'=>true, 'searchPlaceholder'=>'Szukaj: zadanie lub projekt…'])</div></div>
    <p class="description">Terminy i postęp z harmonogramów projektów Twojej firmy, do których masz przydzielony dostęp. Widok tylko do odczytu.</p>
    <div class="card">@include('client.projects.tasks', ['board'=>true])<div class="pagination-wrap">{{ $tasks->links() }}</div></div>
</div>
@endsection
