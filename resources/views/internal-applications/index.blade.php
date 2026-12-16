@extends('layouts.app')
@section('title', 'Aplikacje wewnętrzne')
@section('content')
@include('internal-applications.styles')
<div class="fp">
    <div class="fp-head"><div><h1>Aplikacje wewnętrzne</h1><p class="fp-muted">Dodawaj pliki HTML, zarządzaj nimi i uruchamiaj z menu po lewej.</p></div>@if($canManage)<a class="fp-btn primary" href="#add-application"><i class="ti ti-upload" aria-hidden="true"></i> Wgraj HTML</a>@endif</div>
    @if(session('success'))<div class="fp-note" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="fp-note fp-error" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
    <div class="fp-note">Wpisane dane i wyliczenia są tymczasowe. Zamknięcie, odświeżenie lub zmiana aplikacji usuwa jej bieżący stan.</div>
    @if($canManage)
    <section class="fp-card" id="add-application"><h2>Dodaj aplikację z pliku HTML</h2><p class="fp-muted">Wpisz nazwę, kliknij „Wybierz plik”, wskaż plik .html z komputera i kliknij „Dodaj aplikację”.</p>
        <form class="ia-form" method="POST" action="{{ route('internal-applications.store') }}" enctype="multipart/form-data" data-no-draft>
            @csrf
            <label>Nazwa aplikacji<input name="name" required maxlength="120" value="{{ old('name') }}"></label>
            <label>Plik HTML<input type="file" name="html_file" accept=".html,.htm" required></label>
            <span class="fp-muted">Jeden plik HTML UTF-8, maks. 2 MB, z osadzonym kodem JavaScript i stylami. Zewnętrzne zasoby mogą być ograniczone.</span>
            <button class="fp-btn primary">Dodaj aplikację</button>
        </form>
    </section>
    @else
    <div class="fp-note">Możesz uruchamiać aplikacje. Wgrywanie, podmiana i usuwanie plików wymaga uprawnień administratora, pełnego dostępu operacyjnego albo zarządzania ustawieniami firmy.</div>
    @endif
    <section class="fp-card ia-table-wrap">
        <table class="ia-table"><thead><tr><th>Nazwa</th><th>Plik</th><th>Rozmiar</th><th>Aktualizacja</th><th data-sortable="false">Akcje</th></tr></thead><tbody>
        @forelse($applications as $application)
            <tr>
                <td><a href="{{ route('internal-applications.show', $application) }}">{{ $application->name }}</a></td>
                <td>{{ $application->original_filename }}</td>
                <td data-sort-value="{{ $application->size }}">{{ number_format($application->size / 1024, 1, ',', ' ') }} KB</td>
                <td data-sort-value="{{ $application->updated_at->timestamp }}">{{ $application->updated_at->timezone('Europe/Warsaw')->format('d.m.Y H:i') }}</td>
                <td><div class="ia-actions"><a class="fp-btn" href="{{ route('internal-applications.show', $application) }}">Uruchom</a>
                    @if($canManage)
                    <details><summary class="fp-btn">Edytuj</summary>
                        <form class="ia-form" method="POST" action="{{ route('internal-applications.update', $application) }}" enctype="multipart/form-data" data-no-draft>
                            @csrf @method('PUT')
                            <label>Nazwa aplikacji<input name="name" value="{{ $application->name }}" required maxlength="120"></label>
                            <label>Podmień plik HTML (opcjonalnie)<input type="file" name="html_file" accept=".html,.htm"></label>
                            <button class="fp-btn primary">Zapisz</button>
                        </form>
                    </details>
                    <form method="POST" action="{{ route('internal-applications.destroy', $application) }}" onsubmit="return confirm('Usunąć aplikację z biblioteki i menu?')">@csrf @method('DELETE')<button class="fp-btn danger">Usuń</button></form>
                    @endif
                </div></td>
            </tr>
        @empty<tr><td colspan="5">Brak aplikacji. @if($canManage)Dodaj pierwszy plik HTML.@else Poproś administratora o dodanie aplikacji.@endif</td></tr>@endforelse
        </tbody></table>
    </section>
</div>
@endsection
