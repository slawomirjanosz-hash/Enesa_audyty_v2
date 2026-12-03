@extends('layouts.app')
@section('page-title', 'Pobierz dane z oferty')
@section('content')
<style>
.offer-import{max-width:1400px;margin:auto}.offer-import .card{background:#fff;border:1px solid #e5e1d8;border-radius:11px;padding:20px;margin:16px 0}.offer-import .btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;border:0;border-radius:8px;padding:10px 16px;background:var(--green);color:#fff;font-weight:700;cursor:pointer;text-decoration:none}.offer-import .btn-soft{background:#edf4ef;color:var(--green)}.offer-import .toolbar{display:flex;align-items:end;gap:12px;flex-wrap:wrap}.offer-import .field{display:grid;gap:6px;flex:1;min-width:220px}.offer-import label{font-weight:700}.offer-import select{padding:9px 11px;border:1px solid #d5d0c5;border-radius:7px;background:#fff;font:inherit;max-width:100%}.offer-import table{width:100%;border-collapse:collapse;font-size:13px}.offer-import th,.offer-import td{padding:10px;border-bottom:1px solid #e5e1d8;text-align:left}.offer-import th{background:#f7f8f5}.offer-import .amount{white-space:nowrap}.offer-import .notice{padding:12px;border-radius:8px;background:#f5f8f5;margin:12px 0}.offer-import .error{background:#fef2f2;color:#991b1b}.offer-import .muted{color:#66736b;font-size:12px}.offer-import .submit-row{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-top:16px}
</style>
<main class="offer-import">
    <a href="{{route('projects.show',[$project,'tab'=>'requirements'])}}">← Materiały i usługi projektu</a>
    <h1>Pobierz dane z oferty</h1>
    <p>{{$project->number}} · {{$project->name}}</p>
    @if(session('success'))<p class="notice" role="status">{{session('success')}}</p>@endif
    @if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{$error}}</li>@endforeach</ul></div>@endif
    <section class="card">
        <form method="GET" action="{{route('projects.requirements.from-offer',$project)}}" class="toolbar">
            <div class="field"><label for="offer-source">Wybierz ofertę</label><select name="offer_id" id="offer-source" required>
                <option value="">Wybierz ofertę…</option>
                @foreach($offers as $candidate)<option value="{{$candidate->id}}" @selected((int)$offer?->id===$candidate->id)>{{$candidate->fullNumber()}} · {{$candidate->offer_title ?: 'Bez tytułu'}} · {{$candidate->company?->name}}</option>@endforeach
            </select></div>
            <button class="btn">Pokaż pozycje</button>
        </form>
        @if($offers->isEmpty())<p>Brak dostępnych ofert. Potrzebny jest dostęp do oferty i jej cen.</p>@endif
    </section>
    @if($offer)
    <section class="card">
        <h2>{{$offer->fullNumber()}} · {{$offer->offer_title}}</h2>
        <p class="notice">Kopiowane są nazwy, ilości, jednostki i ceny netto bez narzutu. Sekcje oferty stają się grupami. Sprawdź typ każdej pozycji. Pozycje trafią do planowanych materiałów i usług.</p>
        @if($offer->company_id !== $project->company_id)<p class="notice">Wybrana oferta dotyczy innego klienta: {{$offer->company?->name}}.</p>@endif
        @if($preview['invalid'])<p class="notice">Pominięto nieprawidłowe lub niepełne pozycje: {{$preview['invalid']}}.</p>@endif
        @if(!$preview['rows'])<p>Oferta nie zawiera pozycji wyceny możliwych do pobrania.</p>@else
        <form method="POST" action="{{route('projects.requirements.from-offer.store',$project)}}">
            @csrf
            <input type="hidden" name="offer_id" value="{{$offer->id}}">
            <input type="hidden" name="version" value="{{$preview['version']}}">
            <input type="hidden" name="selection_present" value="1">
            <div style="overflow-x:auto"><table>
                <thead><tr><th data-sortable="false"><input type="checkbox" id="offer-all-rows" checked aria-label="Zaznacz wszystkie pozycje"></th><th>Grupa</th><th>Pozycja</th><th>Typ</th><th>Ilość</th><th>Jednostka</th><th>Cena netto bez narzutu</th><th>Wartość netto</th></tr></thead>
                <tbody>
                @foreach($preview['rows'] as $key=>$row)
                @php($copied = in_array($key,$importedKeys,true))
                <tr>
                    <td><input type="checkbox" class="offer-row-check" name="row_keys[]" value="{{$key}}" aria-label="Pobierz: {{$row['name']}}" @checked(!$copied && (!old('selection_present') || in_array($key,old('row_keys',[])))) @disabled($copied)></td>
                    <td>{{$row['group_name']}}</td><td title="{{$row['description'] ?? $row['name']}}">{{$row['name']}} @if($copied)<span class="muted">(już skopiowano)</span>@endif</td>
                    <td><select name="types[{{$key}}]" aria-label="Typ pozycji: {{$row['name']}}" @disabled($copied)><option value="material" @selected(old('types.'.$key,$row['type'])==='material')>Materiał</option><option value="service" @selected(old('types.'.$key,$row['type'])==='service')>Usługa</option></select></td>
                    <td data-sort-value="{{$row['quantity']}}">{{number_format($row['quantity'],2,',',' ')}}</td><td>{{$row['unit']}}</td>
                    <td class="amount" data-sort-value="{{$row['unit_cost']}}">{{$row['unit_cost']===null?'—':number_format($row['unit_cost'],2,',',' ').' zł'}}</td>
                    <td class="amount" data-sort-value="{{$row['estimated_cost']}}">{{$row['estimated_cost']===null?'—':number_format($row['estimated_cost'],2,',',' ').' zł'}}</td>
                </tr>
                @endforeach
                </tbody>
            </table></div>
            @php($hasNewRows = count(array_diff(array_keys($preview['rows']),$importedKeys)) > 0)
            <div class="submit-row"><button class="btn" @disabled(!$hasNewRows)>{{$hasNewRows?'Pobierz zaznaczone pozycje':'Wszystkie pozycje już pobrano'}}</button><a class="btn btn-soft" href="{{route('projects.show',[$project,'tab'=>'requirements'])}}">Anuluj</a></div>
        </form>
        @endif
    </section>
    @endif
</main>
<script>
const offerAll = document.getElementById('offer-all-rows');
const offerRows = [...document.querySelectorAll('.offer-row-check:not(:disabled)')];
function syncOfferSelection(){if(!offerAll)return;const count=offerRows.filter(row=>row.checked).length;offerAll.disabled=offerRows.length===0;offerAll.checked=offerRows.length>0&&count===offerRows.length;offerAll.indeterminate=count>0&&count<offerRows.length;}
offerAll?.addEventListener('change',()=>{offerRows.forEach(row=>row.checked=offerAll.checked);syncOfferSelection();});
offerRows.forEach(row=>row.addEventListener('change',syncOfferSelection));
syncOfferSelection();
</script>
@endsection
