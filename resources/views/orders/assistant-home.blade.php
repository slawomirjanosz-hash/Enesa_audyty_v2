@extends('layouts.app')
@section('page-title','Asystent kancelarii')
@push('styles')
@include('document-engine::style')
@endpush
@section('content')
<div class="de-workspace assistant-home">
<header class="de-header app-search-header"><div><span class="assistant-eyebrow">TWOJA KANCELARIA</span><h1>Asystent kancelarii</h1><p>Sprawy, korespondencja i dokumenty. Wybierz, czym chcesz się zająć.</p></div><div class="de-actions"><a class="de-btn" href="{{ route('orders.clients') }}"><i class="ti ti-users"></i> Klienci</a>@if(app(\App\Modules\Orders\Services\OrderAccess::class)->manageMailRules(auth()->user()))<a class="de-btn" href="{{ route('orders.rules.index') }}">Reguły poczty</a>@endif @if(app(\App\Modules\Orders\Services\OrderAccess::class)->configureMailboxes(auth()->user()))<a class="de-btn" href="{{ route('orders.settings') }}"><i class="ti ti-settings"></i> Połączenia pocztowe</a>@endif</div></header>
@include('orders.flash')
@if($review->isNotEmpty() || $deadlines->isNotEmpty())
<section class="assistant-attention"><div><span class="assistant-eyebrow">NAJBLIŻSZY KROK</span><h2>Wymaga Twojej uwagi</h2></div><div class="assistant-attention-items">
@foreach($review as $version)<a href="{{ route('document-engine.show', $version->document) }}"><i class="ti ti-file-check"></i><div><strong>{{ $version->document->title }}</strong><span>Dokument do sprawdzenia · wersja {{ $version->number }}</span></div><i class="ti ti-arrow-right"></i></a>@endforeach
@foreach($deadlines as $case)<a href="{{ route('orders.show', $case) }}"><i class="ti ti-calendar-event"></i><div><strong>{{ $case->title }}</strong><span>{{ $case->company->name }} · termin {{ $case->due_date->format('d.m.Y') }}</span></div><i class="ti ti-arrow-right"></i></a>@endforeach
</div></section>
@endif
<div class="assistant-tiles">
@foreach([
['Sprawy i zadania','Prowadź sprawy i zaplanuj pracę zespołu.','briefcase',route('orders.index'),'Sprawy: '.$counts['cases']],
['Poczta','Odbierz wiadomości i sprawdź propozycje AI.','mail',route('orders.area','mail'),'Wiadomości: '.$counts['mail']],
['Postępowania','Sprawy upadłościowe i dane postępowań.','building-bank',route('orders.area','proceedings'),'Postępowania: '.$counts['proceedings']],
['Dokumenty','Przygotuj pismo, sprawdź PDF i zatwierdź wersję.','files',route('orders.area','documents'),'Dokumenty: '.$counts['documents']],
['Czas pracy','Zapisuj wykonane czynności i czas dla klienta.','clock',route('orders.area','time'),'Ewidencja i rozliczenia'],
] as [$label,$description,$icon,$url,$meta])
<a class="assistant-tile" href="{{ $url }}"><div class="assistant-tile-top"><i class="ti ti-{{ $icon }}"></i><span>{{ $meta }}</span></div><h2>{{ $label }}</h2><p>{{ $description }}</p><span class="assistant-tile-link">Otwórz <i class="ti ti-arrow-up-right"></i></span></a>
@endforeach
@foreach([['Wpływy i wydatki','Operacje finansowe postępowania.','receipt'],['Sprawozdania','Sprawozdania z działalności syndyka.','chart-bar'],['Połączenie z KRZ','Wymiana danych i dokumentów z rejestrem.','arrows-exchange']] as [$label,$description,$icon])
<div class="assistant-tile assistant-tile-planned" aria-disabled="true"><div class="assistant-tile-top"><i class="ti ti-{{ $icon }}"></i><span>Kolejny etap</span></div><h2>{{ $label }}</h2><p>{{ $description }}</p><span class="assistant-tile-link">Planowana funkcja</span></div>
@endforeach
</div>
<footer class="assistant-footer"><a href="{{ route('orders.mine') }}">Moje zadania</a>@can('document-templates.manage')<a href="{{ route('document-engine.templates') }}">Szablony dokumentów</a>@endcan</footer>
</div>
@endsection
