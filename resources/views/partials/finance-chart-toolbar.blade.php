<div class="chart-toolbar">
    <label class="tool-label" for="cashflow-resolution">Rozdzielczość:</label>
    <input type="number" id="cashflow-resolution" min="1" step="1" value="7" inputmode="numeric" aria-label="Rozdzielczość wykresu w dniach" style="width:76px;padding:7px 10px;border:1px solid #d8d3c8;border-radius:7px;font:inherit;font-size:12px;background:#fff;color:inherit">
    <span class="tool-label">dni</span>
    <span class="chart-range" id="cashflow-range"></span>
    <button type="button" class="tool-btn active" id="cashflow-cumulative">Narastająco</button>
    <button type="button" class="tool-btn" id="cashflow-reset">Resetuj</button>
</div>
