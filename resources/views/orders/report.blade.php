<!doctype html><html lang="pl"><head><meta charset="utf-8"><title>Raport {{ $order->number() }}</title><style>
@page{margin:22mm}body{font-family:"DejaVu Sans",sans-serif;font-size:12px;color:#243b30;line-height:1.55;max-width:950px;margin:35px auto;padding:20px}h1{font-size:25px}h2{font-size:17px;border-bottom:1px solid #dfe5df;padding-bottom:7px;margin-top:27px}.meta{color:#66766d}.body{white-space:pre-wrap;overflow-wrap:anywhere}table{border-collapse:collapse;width:100%;font-size:11px}th,td{text-align:left;vertical-align:top;padding:9px;border-bottom:1px solid #dfe5df}.badge{color:#1a4d3a}footer{margin-top:30px;font-size:10px;color:#66766d}@media print{body{margin:0;padding:0;max-width:none}}
</style></head><body>
<p class="meta">{{ $appBrand?->name ?? 'Enesa' }} · {{ $clientReport?'Raport dla klienta':'Raport wewnętrzny' }}</p>
<h1>{{ $order->title }}</h1><p>{{ $order->number() }} · {{ $order->company->name }}</p>
<p><strong>Status:</strong> {{ $statuses[$order->status] }}<br><strong>Prowadzący:</strong> {{ $order->owner?->name }}<br><strong>Termin planowany:</strong> {{ $order->due_date?->format('d.m.Y') ?? 'Nie ustalono' }}<br><strong>Faktyczne zakończenie:</strong> {{ $order->completed_at?->timezone('Europe/Warsaw')->format('d.m.Y H:i') ?? 'Nie zakończono' }}</p>
<h2>Zakres zlecenia</h2><p class="body">{{ $order->description }}</p>
@if(!$clientReport)<h2>Ocena i plan</h2><p class="body">{{ $order->assessment }}</p><p>Szacowany czas: {{ $order->estimated_minutes ?? 'Nie określono' }} min.</p>@endif
<h2>Wynik realizacji</h2><p class="body">{{ $order->summary ?: 'Nie zapisano jeszcze podsumowania.' }}</p>
<h2>{{ $clientReport?'Wykonane prace':'Zadania' }}</h2>
<table><thead><tr><th>Zadanie</th><th>Status</th><th>Termin</th><th>Wykonano</th><th>Wynik</th></tr></thead><tbody>
@foreach($order->tasks->filter(fn($t)=>!$clientReport || $t->status==='completed') as $task)<tr><td>{{ $task->title }}</td><td>{{ $taskStatuses[$task->status] }}</td><td>{{ $task->due_date?->format('d.m.Y') ?? '—' }}</td><td>{{ $task->completed_at?->timezone('Europe/Warsaw')->format('d.m.Y H:i') ?? '—' }}</td><td>{{ $task->result }}</td></tr>@endforeach
</tbody></table>
<h2>Czas pracy{{ $canBill?' i rozliczenie':'' }}</h2><p>Łącznie: {{ $order->times->sum('minutes') }} min ({{ number_format($order->times->sum('minutes')/60,2,',',' ') }} godz.).</p>
@if($canBill)<p>Wartość czasu pracy: {{ number_format($order->recordedAmount()/100,2,',',' ') }} zł netto.<br><strong>Kwota do rozliczenia: {{ number_format(($order->fixed_amount_cents ?? $order->recordedAmount())/100,2,',',' ') }} zł netto.</strong></p>@endif
@if(!$clientReport)
<table><thead><tr><th>Dzień</th><th>Pracownik</th><th>Czynność</th><th>Minuty</th></tr></thead><tbody>@foreach($order->times as $time)<tr><td>{{ $time->work_date->format('d.m.Y') }}</td><td>{{ $time->user?->name }}</td><td>{{ $time->description }}</td><td>{{ $time->minutes }}</td></tr>@endforeach</tbody></table>
@endif
<h2>Dokumenty{{ $clientReport?' zatwierdzone':'' }}</h2><ul>@foreach($order->documents->filter(fn($d)=>!$clientReport || $d->legal_stage==='approved') as $doc)<li>{{ $doc->original_filename }} — wersja {{ $doc->legal_version }}</li>@endforeach</ul>
@if(!$clientReport)<h2>Postępowania</h2>@foreach($order->proceedings as $p)<p>{{ $p->court }} · {{ $p->signature }} · {{ $p->krz_reference }}</p>@endforeach
<h2>Historia czynności</h2>@foreach($order->events->sortBy('id') as $event)<p><span class="meta">{{ $event->created_at->timezone('Europe/Warsaw')->format('d.m.Y H:i') }} · {{ $event->user?->name ?? 'System' }}</span><br>{{ $event->description }}</p>@endforeach
@endif
<footer>Wygenerowano {{ now()->timezone('Europe/Warsaw')->format('d.m.Y H:i') }} · {{ $order->number() }}</footer>
</body></html>
