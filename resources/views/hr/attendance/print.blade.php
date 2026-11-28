<!doctype html><html lang="pl"><head><meta charset="utf-8"><title>Lista obecności — {{ $employee->name }}</title>
<style>
@page{size:A4 portrait;margin:12mm 14mm}*{box-sizing:border-box}body{font-family:Arial,sans-serif;color:#111;font-size:10pt;margin:0}.print-controls{padding:18px;background:#f5f5f0}.print-controls button{padding:9px 16px;cursor:pointer}.sheet{break-after:page;max-width:182mm;margin:18px auto}.sheet:last-child{break-after:auto}h1{font-size:17pt;text-align:center;margin:0 0 8px}h2{font-size:12pt;text-align:center;margin:0 0 7px}.company{text-align:center;font-size:10pt}.stamp{margin:12px 0}.attendance-print{border-collapse:collapse;width:100%;font-size:9pt;table-layout:fixed}.attendance-print th,.attendance-print td{border:1px solid #bbb;padding:4px 5px;text-align:center;height:6.2mm;overflow-wrap:anywhere}.attendance-print th{background:#eee;height:10mm}.attendance-print .notes{text-align:left}.off{background:#f2f2f2;color:#666}.summary{font-weight:bold;margin:12px 0 6px}.approval{margin-top:18px}.note{font-size:8pt;color:#555}@media print{.print-controls{display:none}.sheet{margin:0;max-width:none}.attendance-print{font-size:8.5pt}.attendance-print tr{break-inside:avoid}}
</style></head><body><div class="print-controls"><button type="button" onclick="window.print()">Drukuj / zapisz PDF</button></div>
@foreach($sheets->reverse() as $sheet)
<section class="sheet"><h1>LISTA OBECNOŚCI</h1><h2>{{ $employee->name }} · {{ $sheet['month']->locale('pl')->translatedFormat('F Y') }}</h2>
@php($fractions=collect($sheet['rows'])->pluck('fraction')->filter()->unique()->map(fn($fraction)=>$fraction==='half'?'1/2 etatu':'pełny etat')->implode(' / ') ?: 'pełny etat')
<div class="company">{{ $appBrand?->name }} · Wymiar czasu pracy: {{ $fractions }}</div><p class="stamp">Pieczęć jednostki organizacyjnej: ................................................</p>
<table class="attendance-print" data-sortable="false"><colgroup><col style="width:7%"><col style="width:16%"><col style="width:18%"><col style="width:16%"><col style="width:18%"><col style="width:25%"></colgroup><thead><tr><th>Dzień</th><th>Rozpoczęcie<br>pracy</th><th>Podpis</th><th>Zakończenie<br>pracy</th><th>Podpis</th><th>Uwagi / nieobecność</th></tr></thead><tbody>
@foreach($sheet['rows'] as $row)
@php($entry=$row['entry'])
@php($visible=$entry && !$entry->excluded_from_auto)
<tr class="{{ $row['off'] && !$visible ? 'off' : '' }}"><td>{{ $row['date']->day }}</td><td>{{ $visible ? (substr((string)$entry->started_at,0,5) ?: '—') : '—' }}</td><td></td><td>{{ $visible ? (substr((string)$entry->finished_at,0,5) ?: '—') : '—' }}</td><td></td><td class="notes">{{ $visible ? ($entry->status==='leave' ? 'UW — '.($entry->notes ?: 'Urlop') : ($entry->status==='present' ? $entry->notes : (\App\Services\HrAttendanceService::STATUSES[$entry->status] ?? '').' '.($entry->notes ?? ''))) : ($row['off'] ?? '') }}</td></tr>
@endforeach
</tbody></table><p class="summary">Podsumowanie: praca {{ number_format($sheet['work']/60,2,',',' ') }} h · urlop {{ number_format($sheet['leave']/60,2,',',' ') }} h · razem {{ number_format(($sheet['work']+$sheet['leave'])/60,2,',',' ') }} h</p>
<p class="note">UW — urlop. Pola „Podpis” są przeznaczone do własnoręcznego podpisania. Wpisy obejmują dane zapisane do {{ today('Europe/Warsaw')->format('d.m.Y') }}.</p><p class="approval">Zatwierdził: ....................................................................</p></section>
@endforeach
</body></html>
