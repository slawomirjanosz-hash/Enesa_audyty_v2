@if($invoice->exists)
@php($workflow = $invoice->workflow_status)
@php($methods = \App\Models\ExpenseInvoice::SETTLEMENT_METHODS)
@php($historyLabels = ['new' => 'Przekazano do rozliczenia', 'read' => 'Odczytano fakturę', 'returned' => 'Zwrócono do uzupełnienia', 'settled' => 'Rozliczono fakturę', 'disputed' => 'Zgłoszono problem', 'closed' => 'Potwierdzono rozliczenie'])
<section class="exp-card">
    <div class="exp-head">
    <h2>Status rozliczenia <span @class(['exp-badge', 'exp-badge-success' => $workflow === 'closed'])>{{ $accounting && $workflow === 'closed' ? 'Rozliczono' : (\App\Models\ExpenseInvoice::WORKFLOW[$workflow] ?? 'Poza obiegiem') }}</span></h2>
    @if($accounting && !$invoice->isExcelImport() && ($invoice->settled_at || in_array($workflow, ['settled', 'closed'], true)))
        <form method="POST" action="{{ route('expenses.reopen', $invoice) }}" data-form-draft="false" onsubmit="return confirm('Cofnąć rozliczenie? Faktura ponownie trafi do rozliczenia, a jej dane będzie można edytować. Historia zostanie zachowana.')">
            @csrf
            <input type="hidden" name="revision" value="{{ $invoice->revision }}">
            <input type="hidden" name="confirm" value="1">
            <button class="exp-btn" type="submit"><i class="ti ti-pencil" aria-hidden="true"></i> Edytuj — cofnij rozliczenie</button>
        </form>
    @endif
    </div>
    @if($invoice->settlement_method)
        <p>{{ $methods[$invoice->settlement_method] }}</p>
    @endif
    <div class="exp-row-actions">@include('expenses.workflow-actions')</div>
    @if($invoice->workflow_history && ($accounting || $invoice->owner_id === auth()->id()))
        <h3 class="exp-history-heading">Historia rozliczenia</h3>
        <div class="exp-history-wrap">
            <table class="exp-history">
                <thead><tr><th>Data i godzina</th><th>Osoba</th><th>Czynność</th></tr></thead>
                <tbody>
                @foreach(array_reverse($invoice->workflow_history) as $event)
                    @php($eventDate = \Carbon\Carbon::createFromFormat('d.m.Y H:i', $event['at'], 'Europe/Warsaw'))
                    <tr>
                        <td data-sort-value="{{ $eventDate->timestamp }}">{{ $event['at'] }}</td>
                        <td>{{ $event['actor'] }}</td>
                        <td>
                            <span>{{ $historyLabels[$event['status']] ?? $event['status'] }}</span>
                            @if($event['method'] ?? null)<span class="exp-muted"> · {{ $methods[$event['method']] ?? $event['method'] }}</span>@endif
                            @if($event['note'])<p class="exp-history-note">{{ $event['note'] }}</p>@endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
@endif
