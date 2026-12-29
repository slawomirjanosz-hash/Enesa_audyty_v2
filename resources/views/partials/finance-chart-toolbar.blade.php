@once
@push('styles')<link rel="stylesheet" href="{{ asset('css/finance-chart-legend.css') }}?v={{ filemtime(public_path('css/finance-chart-legend.css')) }}">@endpush
@endonce
<div class="chart-toolbar">
    <label class="tool-label" for="cashflow-resolution">Rozdzielczość:</label>
    <input type="number" id="cashflow-resolution" min="1" step="1" value="7" inputmode="numeric" aria-label="Rozdzielczość wykresu w dniach" style="width:76px;padding:7px 10px;border:1px solid #d8d3c8;border-radius:7px;font:inherit;font-size:12px;background:#fff;color:inherit">
    <span class="tool-label">dni</span>
    <span class="chart-range" id="cashflow-range"></span>
    <button type="button" class="tool-btn active" id="cashflow-cumulative">Narastająco</button>
    <button type="button" class="tool-btn" id="cashflow-reset">Resetuj</button>
</div>
<p class="finance-legend-help" id="cashflow-legend-help">Kliknięcia w legendzie: ukryj → pomiń w symulacji → przywróć.</p>
<div class="finance-chart-legend" id="cashflow-legend" role="group" aria-label="Składniki wykresu finansowego" aria-describedby="cashflow-legend-help">
    @foreach([
        ['Faktury', '#15803d', false], ['Koszty', '#b91c1c', false],
        ['Planowane faktury', '#7c3aed', false], ['Planowane koszty', '#d97706', false],
        ['Zysk / strata', '#2563eb', true], ['Prognozowany wynik', '#7c3aed', true], ['Wartość kontraktu', '#64748b', true],
    ] as $index => [$label, $color, $line])
    <button type="button" class="tool-btn finance-series" data-cashflow-series="{{ $index }}" data-state="visible" aria-pressed="true" aria-label="{{ $label }}: Widoczny. Ukryj na wykresie." style="--series-color:{{ $color }}">
        <span class="finance-series-swatch {{ $line ? 'is-line' : '' }}" aria-hidden="true"></span><span class="finance-series-name">{{ $label }}</span><small data-cashflow-series-state hidden></small>
    </button>
    @endforeach
</div>
<p id="cashflow-simulation" class="finance-chart-simulation" role="status" aria-live="polite" hidden></p>
