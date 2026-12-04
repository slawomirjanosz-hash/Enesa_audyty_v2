<section style="margin-bottom:20px;" aria-label="Historia działań CRM">
    <div style="display:flex;align-items:center;justify-content:space-between;font-size:12px;font-weight:700;color:#555;margin-bottom:7px;">Historia działań
        @if($historyCanAddAction ?? false)<button type="button" class="btn-icon btn-icon-view" data-lead-action-open title="Dodaj działanie" aria-label="Dodaj działanie"><span aria-hidden="true">+</span></button>@endif
    </div>
    <div id="{{ $historyPrefix }}-activity-history" style="display:grid;gap:8px;"></div>
</section>
<details id="{{ $historyPrefix }}-linked-tasks-section" style="margin-bottom:20px;">
    <summary style="cursor:pointer;font-family:'Manrope',sans-serif;font-size:12px;font-weight:700;color:#555;margin-bottom:7px;">Powiązane zadania <span id="{{ $historyPrefix }}-linked-tasks-count" style="color:#888;font-weight:400;"></span></summary>
    <div id="{{ $historyPrefix }}-linked-tasks" style="display:grid;gap:7px;"></div>
</details>
