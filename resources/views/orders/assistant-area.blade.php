@extends('layouts.app')
@section('page-title', $title)
@push('styles')
@include('document-engine::style')
@include('orders.work-assets')
@endpush
@section('content')
<div class="de-workspace">
<header class="de-header"><div><a class="de-back" href="{{ route('orders.home') }}">Asystent kancelarii</a><h1>{{ $title }}</h1><p>{{ ['mail'=>'Wątki korespondencji w Twoich sprawach. Każdy wpis pokazuje ostatnią wiadomość.','documents'=>'Projekty, podgląd PDF i zatwierdzanie dokumentów.','proceedings'=>'Postępowania powiązane z prowadzonymi sprawami.','time'=>'Zarejestrowane czynności i czas pracy.'][$area] }}</p></div>
@if($area === 'mail' && app(\App\Modules\Orders\Services\OrderAccess::class)->allowed(auth()->user(),'orders.settings'))<a class="de-btn" href="{{ route('orders.settings') }}">Ustawienia poczty</a>@endif
@if($area === 'documents')@can('document-templates.manage')<a class="de-btn" href="{{ route('document-engine.templates') }}">Szablony dokumentów</a>@endcan @endif
</header>
@include('orders.flash')
<div data-order-work data-work-poll="{{ route('orders.work.status') }}">
@include('orders.work-activity', ['activities' => app(\App\Modules\Orders\Services\OrderWorkStatus::class)->activities(auth()->user())])
</div>
@if($area === 'mail')@include('orders.mail-receive')@endif
@if($area !== 'mail')
<details class="de-card"><summary>{{ ['documents'=>'Przygotuj nowy dokument','proceedings'=>'Dodaj postępowanie w sprawie','time'=>'Zarejestruj czas w sprawie'][$area] }}</summary><p>Wybierz sprawę, z którą powiążemy dane.</p><div class="de-case-picker">@forelse($cases as $case)
@if(app(\App\Modules\Orders\Services\OrderAccess::class)->manage(auth()->user(),$case))
<a href="{{ $area === 'documents' ? route('document-engine.create',['subject_type'=>'legal-order','subject_id'=>$case->id]) : route('orders.show',[$case,'tab'=>$area === 'time' ? 'time' : 'proceedings']) }}">{{ $case->title }} <small>{{ $case->company->name }}</small></a>
@endif
@empty<p>Najpierw utwórz sprawę w sekcji „Sprawy i zadania”.</p>@endforelse</div></details>
@endif
<section class="de-card" @if($area === 'mail') data-mail-threads @endif>
@forelse($items as $item)
<article class="de-list-row">
@if($area === 'documents')
@php($latest = $item->versions->first())
<div><a href="{{ route('document-engine.show',$item) }}"><strong>{{ $item->title }}</strong></a><p>{{ $latest?->isApproved() ? 'Zatwierdzony' : 'Projekt do sprawdzenia' }} · wersja {{ $latest?->number }}</p></div><a class="de-btn" href="{{ route('document-engine.show',$item) }}">Otwórz dokument</a>
@else
<div><a href="{{ route('orders.show', [$item->order, 'tab'=>['mail'=>'messages','time'=>'time','proceedings'=>'proceedings'][$area]]).($area === 'mail' ? '#message-'.$item->id : '') }}"><strong>{{ $area === 'mail' ? $item->subject : ($area === 'time' ? $item->description : $item->signature) }}</strong></a>
<p>{{ $area === 'mail' ? 'Sprawa: ' : '' }}{{ $item->order->title }} · {{ $item->order->company->name }}</p>
@if($area === 'mail')<p><strong>Wątek · {{ $item->order->messages_count }} {{ (int) $item->order->messages_count === 1 ? 'wiadomość' : 'wiadomości' }}</strong></p><p>{{ $item->direction === 'outgoing' ? 'Kancelaria' : $item->sender }} · {{ ($item->received_at ?? $item->sent_at ?? $item->created_at)->timezone('Europe/Warsaw')->format('d.m.Y H:i') }}</p><p>Fragment: {{ \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', $item->conversation_text ?: 'Brak nowej treści. Otwórz pełną wiadomość.'),180) }}</p><a href="{{ route('orders.show',[$item->order,'tab'=>'messages']).'#message-'.$item->id }}">Otwórz wątek i całą korespondencję →</a>
@elseif($area === 'time')<p>{{ $item->work_date->format('d.m.Y') }} · {{ $item->user?->name }} · <strong>{{ $item->minutes }} min</strong></p>
@else<p>{{ $item->court }} · {{ $item->type }}</p>@endif
</div>
@endif
</article>
@empty<div class="de-empty"><i class="ti ti-inbox"></i><h2>{{ $area === 'mail' ? 'Tutaj pojawi się korespondencja' : 'Możesz zacząć od wybrania sprawy' }}</h2><p>{{ $area === 'mail' ? 'Wiadomości z podłączonej poczty pojawią się po synchronizacji.' : 'Nowe dane zostaną powiązane ze sprawą i będą dostępne również tutaj.' }}</p><a class="de-btn" href="{{ route('orders.index') }}">Przejdź do spraw</a></div>@endforelse
{{ $items->links() }}
</section></div>
@endsection
