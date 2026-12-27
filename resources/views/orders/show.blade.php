@extends('layouts.app')
@section('page-title','Sprawa')
@php($initialCaseTab = in_array(request('tab'), ['overview','tasks','messages','documents','time','proceedings','history'], true) ? request('tab') : 'overview')
@push('styles')
@include('orders.style') @include('orders.workspace-style') @include('orders.compact-style')
@include('document-engine::style')
@include('orders.initial-tab')
<link rel="stylesheet" href="{{ asset('css/proceeding-picker.css') }}?v={{ filemtime(public_path('css/proceeding-picker.css')) }}">
@include('orders.work-assets')
@endpush
@section('content')
@php($closed = in_array($order->status, ['completed', 'cancelled'], true))
<div class="orders case-workspace case-simple">
@include('orders.flash')
<header class="o-card"><div class="case-inline"><a class="o-btn" href="{{ route('orders.index') }}">Wszystkie zlecenia</a><h1>{{ $order->title }}</h1><span class="o-badge">{{ $statuses[$order->status] }}</span>
@if($canManage)<form method="POST" action="{{ route('orders.destroy', $order) }}" onsubmit="return confirm('Usunąć to zlecenie z aktywnego widoku? Jego dane i dokumenty zostaną zachowane w zapleczu.');" data-no-draft>@csrf @method('DELETE')<input type="hidden" name="confirm_delete" value="1"><button class="o-btn case-delete">Usuń zlecenie</button></form>@endif</div>
<div class="case-meta"><span>{{ $order->number() }}</span><span>{{ $order->company->name }}</span><span>{{ $order->owner?->name }}</span><span>Termin: {{ $order->due_date?->format('d.m.Y') ?? 'Nie ustalono' }}</span><a href="#overview">Edytuj dane</a>@if(app(\App\Modules\Orders\Services\OrderAccess::class)->configureMailboxes(auth()->user()))<a href="{{ route('orders.settings') }}#mail-range">Zakres pobierania poczty</a>@endif</div>
</header>
<nav class="o-tabs case-section-nav" aria-label="Sekcje sprawy" data-case-tabs>
@foreach(['overview'=>'Przegląd','tasks'=>'Zadania','messages'=>'Korespondencja','documents'=>'Dokumenty','time'=>'Czas pracy','proceedings'=>'Postępowania','history'=>'Historia'] as $key=>$label)
<a href="{{ route('orders.show',[$order,'tab'=>$key]) }}" data-tab-link="{{ $key }}" @if($initialCaseTab === $key) aria-current="page" @endif>{{ $label }}</a>
@endforeach
</nav>
<div data-order-work data-work-poll="{{ route('orders.case.work.status', $order) }}">
@include('orders.work-activity', ['activities' => app(\App\Modules\Orders\Services\OrderWorkStatus::class)->activities(auth()->user(), $order)])
</div>
<div data-case-tab="overview" @if($initialCaseTab !== 'overview') hidden @endif>@include('orders.case-assistant')</div>
<div data-case-tab="messages" @if($initialCaseTab !== 'messages') hidden @endif>@include('orders.messages')</div>
<section id="documents" class="o-card" data-case-tab="documents" @if($initialCaseTab !== 'documents') hidden @endif><div class="de-header"><h2>Dokumenty sprawy</h2>@if($canManage && !$closed)<a class="de-btn primary" href="{{ route('document-engine.create',['subject_type'=>'legal-order','subject_id'=>$order->id]) }}">Przygotuj z szablonu</a>@endif</div>
@foreach(\App\Modules\DocumentEngine\Models\GeneratedDocument::where('subject_type','legal-order')->where('subject_id',$order->id)->with('versions')->latest('id')->get() as $generated)
<div class="de-list-row"><div><strong>{{ $generated->title }}</strong><p>Wersja {{ $generated->versions->first()?->number }} · {{ $generated->versions->first()?->isApproved() ? 'Zatwierdzony' : 'Projekt do sprawdzenia' }}</p></div><a class="de-btn" href="{{ route('document-engine.show',$generated) }}">Podgląd i wersje</a></div>
@endforeach
<h3>Załączniki i pliki sprawy</h3>
<div class="o-scroll"><table class="o-table"><thead><tr><th>Plik</th><th>Etap</th><th>Wersja</th><th>Rozmiar</th><th>Dodano</th></tr></thead><tbody>
@forelse($order->documents as $document)<tr><td><a href="{{ route('orders.download',[$order,$document]) }}">{{ $document->original_filename }}</a></td><td>{{ ['source'=>'Źródłowy','draft'=>'Roboczy','approved'=>'Zatwierdzony'][$document->legal_stage] ?? 'Źródłowy' }}</td><td>{{ $document->legal_version }}</td><td data-sort-value="{{ $document->size }}">{{ $document->formattedSize() }}</td><td data-sort-value="{{ $document->created_at->timestamp }}">{{ $document->created_at->format('d.m.Y H:i') }}</td></tr>
@empty<tr><td colspan="5">Brak dokumentów.</td></tr>@endforelse</tbody></table></div>
@if(!$closed)<details><summary>Dodaj dokument lub kolejną wersję</summary><form method="POST" action="{{ route('orders.upload',$order) }}" enctype="multipart/form-data" class="o-form">@csrf
<label>Plik (do 25 MB)<input type="file" name="file" required></label><div class="o-grid"><label>Etap<select name="stage"><option value="source">Źródłowy</option><option value="draft">Roboczy</option><option value="approved">Zatwierdzony</option></select></label>
<label>Numer wersji<input name="version" type="number" min="1" value="1" required></label></div><button class="o-btn primary">Dodaj dokument</button></form></details>@endif
</section>

<details class="case-extra" id="overview" data-case-tab="overview" @if($initialCaseTab !== 'overview') hidden @endif><summary>Dane sprawy i status</summary><section id="overview-content" class="o-card case-overview"><div class="case-section-heading"><div><p class="case-eyebrow">KONTEKST SPRAWY</p><h2>Dane i zakres sprawy</h2></div><i class="ti ti-notes case-section-icon" aria-hidden="true"></i></div>
        <p class="o-body case-overview-description">{{ \Illuminate\Support\Str::limit($order->description ?? 'Uzupełnij opis, aby zespół wiedział, jaki jest cel zlecenia.', 500) }}</p>
        @if($order->assessment)<div class="case-assessment"><strong>Ustalenia prowadzącego</strong><p class="o-body">{{ $order->assessment }}</p></div>@endif
        @if($order->summary)<div class="case-assessment"><strong>Podsumowanie wyniku</strong><p class="o-body">{{ $order->summary }}</p></div>@endif
        @if($canManage)<details class="case-disclosure"><summary><span><i class="ti ti-pencil" aria-hidden="true"></i>Edytuj dane, zespół i zakres zlecenia</span><i class="ti ti-chevron-down" aria-hidden="true"></i></summary><div class="case-editor"><form method="POST" action="{{ route('orders.update',$order) }}" class="o-form">@csrf @method('PUT')
<label>Tytuł<input name="title" value="{{ old('title',$order->title) }}" required maxlength="255"></label>
<label>Opis zlecenia<textarea name="description">{{ old('description',$order->description) }}</textarea></label>
<div class="o-grid"><label>Status<select name="status">@foreach($statuses as $key=>$label)<option value="{{ $key }}" @selected(old('status',$order->status)===$key)>{{ $label }}</option>@endforeach</select></label>
<label>Planowany termin<input name="due_date" type="date" value="{{ old('due_date',$order->due_date?->format('Y-m-d')) }}"></label>
<label>Prowadzący<select name="owner_id">@foreach($workers as $worker)<option value="{{ $worker->id }}" @selected(old('owner_id',$order->owner_id)==$worker->id)>{{ $worker->name }}</option>@endforeach</select></label>
<label>Szacowany czas (minuty)<input name="estimated_minutes" type="number" min="0" max="1000000" value="{{ old('estimated_minutes',$order->estimated_minutes) }}"></label></div>
@if(app(\App\Modules\Orders\Services\OrderAccess::class)->allowed(auth()->user(),'orders.manage'))
<fieldset><legend>Zespół zlecenia</legend>@foreach($workers as $worker)<label class="o-check"><input type="checkbox" name="members[]" value="{{ $worker->id }}" @checked(in_array($worker->id,old('members',$order->members->pluck('id')->all())))> {{ $worker->name }}</label>@endforeach</fieldset>
@else @foreach($order->members as $member)<input type="hidden" name="members[]" value="{{ $member->id }}">@endforeach @endif
<label>Ocena zakresu i nakładu pracy<textarea name="assessment">{{ old('assessment',$order->assessment) }}</textarea></label>
<label>Podsumowanie wyniku (wymagane przy zakończeniu)<textarea name="summary">{{ old('summary',$order->summary) }}</textarea></label>
@if($canBill)<div class="o-grid"><label>Stawka godzinowa netto (PLN)<input name="hourly_rate" inputmode="decimal" value="{{ old('hourly_rate',number_format($order->hourly_rate_cents/100,2,'.','')) }}"></label>
<label>Uzgodniona kwota końcowa netto (PLN, opcjonalnie)<input name="fixed_amount" inputmode="decimal" value="{{ old('fixed_amount',$order->fixed_amount_cents!==null?number_format($order->fixed_amount_cents/100,2,'.',''):'') }}"></label></div>@endif
<button class="o-btn primary">Zapisz zlecenie</button>
</form></div></details>@endif
        @if($order->completed_at)<p class="o-muted">Zakończono {{ $order->completed_at->timezone('Europe/Warsaw')->format('d.m.Y H:i') }}</p>@endif
    </section>
</details>
<div id="tasks" data-case-tab="tasks" @if($initialCaseTab !== 'tasks') hidden @endif>@include('orders.tasks')</div>
<div data-case-tab="time" @if($initialCaseTab !== 'time') hidden @endif><section id="time" class="o-card"><h2>Czas i rozliczenie</h2>
<p>Zarejestrowano <strong>{{ number_format($order->times->sum('minutes')/60,2,',',' ') }} godz.</strong> ({{ $order->times->sum('minutes') }} min).</p>
@if($canBill)<div class="o-grid"><div><p class="o-muted">Wartość według stawek zapisanych przy pracy</p><h3>{{ number_format($order->recordedAmount()/100,2,',',' ') }} zł netto</h3></div><div><p class="o-muted">Proponowana kwota do rozliczenia</p><h3>{{ number_format(($order->fixed_amount_cents ?? $order->recordedAmount())/100,2,',',' ') }} zł netto</h3><p class="o-muted">{{ $order->fixed_amount_cents!==null?'Uzgodniona kwota końcowa':'Na podstawie czasu pracy' }}</p></div></div>@endif
<p class="o-muted">Zapis czasu zachowuje stawkę obowiązującą w chwili rejestracji. Zestawienie służy przygotowaniu rozliczenia.</p>
<div class="o-scroll"><table class="o-table"><thead><tr><th>Dzień</th><th>Pracownik</th><th>Czynność</th><th>Minuty</th>@if($canBill)<th>Stawka netto</th>@endif</tr></thead><tbody>
@forelse($order->times as $time)<tr><td data-sort-value="{{ $time->work_date->format('Y-m-d') }}">{{ $time->work_date->format('d.m.Y') }}</td><td>{{ $time->user?->name }}</td><td>{{ $time->description }}</td><td>{{ $time->minutes }}</td>@if($canBill)<td data-sort-value="{{ $time->hourly_rate_cents }}">{{ number_format($time->hourly_rate_cents/100,2,',',' ') }} zł</td>@endif</tr>@empty<tr><td colspan="{{ $canBill?5:4 }}">Brak zapisów czasu.</td></tr>@endforelse
</tbody></table></div>
@if(!$closed)<details><summary>Zarejestruj czas pracy</summary><form method="POST" action="{{ route('orders.time',$order) }}" class="o-form">@csrf
<div class="o-grid"><label>Dzień<input name="work_date" type="date" value="{{ today()->format('Y-m-d') }}" max="{{ today()->format('Y-m-d') }}" required></label><label>Czas w minutach<input name="minutes" type="number" min="1" max="1440" required></label></div>
<label>Zadanie (opcjonalnie)<select name="legal_order_task_id"><option value="">Całe zlecenie</option>@foreach($order->tasks as $task)<option value="{{ $task->id }}">{{ $task->title }}</option>@endforeach</select></label>
<label>Wykonana czynność<textarea name="description" required></textarea></label><button class="o-btn primary">Zapisz czas</button></form></details>@endif
</section>
</div>
<div data-case-tab="proceedings" @if($initialCaseTab !== 'proceedings') hidden @endif><section id="proceedings" class="o-card"><h2>Postępowania i pisma sądowe</h2><p class="o-muted">Dane postępowań i dokumenty źródłowe. Pisma możesz przygotować z szablonów w zakładce Dokumenty. Połączenie z KRZ jest planowane w kolejnym etapie.</p>
@forelse($order->proceedings as $proceeding)<div class="o-item"><h3>{{ $proceeding->signature }}</h3><p>{{ $proceeding->court }} · {{ $proceeding->type }}</p><p class="o-muted">Identyfikator KRZ: {{ $proceeding->krz_reference ?? 'Nie podano' }}</p><p class="o-body">{{ $proceeding->participants }}</p><p class="o-body">{{ $proceeding->notes }}</p></div>@empty<p class="o-muted">Nie dodano postępowań.</p>@endforelse
@if($canManage && !$closed)<details><summary>Dodaj postępowanie</summary><form method="POST" action="{{ route('orders.proceedings',$order) }}" class="o-form">@csrf
<div class="o-grid proceeding-form-grid">
@include('orders.proceeding-picker', ['id'=>'proceeding-court','name'=>'court','kind'=>'court','label'=>'Sąd','required'=>true,'placeholder'=>'np. Gliwice, Warszawa, okręgowy'])
<label>Sygnatura<input name="signature" value="{{ old('signature') }}" maxlength="255" required></label>
@include('orders.proceeding-picker', ['id'=>'proceeding-type','name'=>'type','kind'=>'type','label'=>'Rodzaj postępowania','placeholder'=>'np. upadłość, układ, egzekucja'])
<label>Identyfikator KRZ<input name="krz_reference" value="{{ old('krz_reference') }}" maxlength="255"></label></div>
<label>Uczestnicy i ich role<textarea name="participants"></textarea></label><label>Uwagi<textarea name="notes"></textarea></label><div><button class="o-btn primary">Dodaj postępowanie</button></div></form></details>@endif
</section>
</div>
<div data-case-tab="history" @if($initialCaseTab !== 'history') hidden @endif><div class="case-inline"><a class="o-btn" href="{{ route('orders.report', [$order, 'audience'=>'internal']) }}" target="_blank" rel="noopener">Raport wewnętrzny</a><a class="o-btn" href="{{ route('orders.report', [$order, 'audience'=>'client']) }}" target="_blank" rel="noopener">Raport dla klienta</a></div><section id="history" class="o-card"><h2>Historia pracy</h2>
@if(!$closed)<form method="POST" action="{{ route('orders.note',$order) }}" class="o-form">@csrf<label>Notatka wewnętrzna<textarea name="note" required></textarea></label><button class="o-btn">Dodaj notatkę</button></form>@endif
@foreach($order->events->sortByDesc('id') as $event)<div class="o-item"><p class="o-muted">{{ $event->created_at->timezone('Europe/Warsaw')->format('d.m.Y H:i') }} · {{ $event->user?->name ?? 'System' }}</p><div class="o-body">{{ $event->description }}</div></div>@endforeach
</section></div>
</div>
<script src="{{ asset('js/proceeding-picker.js') }}?v={{ filemtime(public_path('js/proceeding-picker.js')) }}" defer></script>
<script src="{{ asset('js/order-workspace.js') }}?v={{ filemtime(public_path('js/order-workspace.js')) }}" defer></script>
<script src="{{ asset('js/assistant-workspace.js') }}?v={{ filemtime(public_path('js/assistant-workspace.js')) }}" defer></script>
@endsection
