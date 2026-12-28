@if(!$invoice->isExcelImport())
    @if($accounting && $invoice->owner_id && (request('tab') === 'all' || $invoice->owner_id !== auth()->id()) && (in_array($workflow,['read','disputed'],true) || ($workflow === null && !$invoice->settled_at)))
        <form method="POST" action="{{ route('expenses.workflow', $invoice) }}" data-form-draft="false" class="exp-operation">
            @csrf
            @isset($tab)<input type="hidden" name="from_list" value="1"><input type="hidden" name="tab" value="{{ $tab }}">@else @if(request('tab') === 'all')<input type="hidden" name="tab" value="all">@endif @endisset
            <input type="hidden" name="action" value="settled">
            <input type="hidden" name="revision" value="{{ $invoice->revision }}">
            <select name="settlement_method" required aria-label="Wybierz działanie" data-expense-operation>
                <option value="">Wybierz działanie</option>
                @foreach($methods as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                <option value="returned">Zastrzeżenia</option>
            </select>
            <button @class(['exp-btn', 'primary', 'exp-icon-btn' => isset($tab)]) type="submit" aria-label="Wykonaj" title="Wykonaj"><i class="ti ti-check" aria-hidden="true"></i>@unless(isset($tab)) Wykonaj @endunless</button>
            <dialog class="exp-card exp-note-dialog" aria-label="Zastrzeżenia">
                <label class="exp-field">Co wymaga poprawy?<textarea name="note" rows="4" maxlength="1000" disabled></textarea></label>
                <div class="exp-actions">
                    <button class="exp-btn" type="button" data-expense-cancel>Anuluj</button>
                    <button class="exp-btn primary" type="submit">Odeślij do uzupełnienia</button>
                </div>
            </dialog>
        </form>
    @elseif($workflow === 'settled' && $invoice->owner_id === auth()->id())
        <form method="POST" action="{{route('expenses.workflow',$invoice)}}" data-form-draft="false">
            @csrf
            @isset($tab)<input type="hidden" name="from_list" value="1"><input type="hidden" name="tab" value="{{ $tab }}">@else @if(request('tab') === 'all')<input type="hidden" name="tab" value="all">@endif @endisset
            <input type="hidden" name="action" value="closed">
            <input type="hidden" name="revision" value="{{$invoice->revision}}">
            <button class="exp-btn exp-icon-btn primary" type="submit" title="Potwierdź rozliczenie" aria-label="Potwierdź rozliczenie"><i class="ti ti-check" aria-hidden="true"></i></button>
        </form>
        <form method="POST" action="{{ route('expenses.workflow', $invoice) }}" data-form-draft="false">
            @csrf
            @isset($tab)<input type="hidden" name="from_list" value="1"><input type="hidden" name="tab" value="{{ $tab }}">@else @if(request('tab') === 'all')<input type="hidden" name="tab" value="all">@endif @endisset
            <input type="hidden" name="action" value="disputed">
            <input type="hidden" name="revision" value="{{ $invoice->revision }}">
            <button class="exp-btn exp-icon-btn" type="button" data-expense-open aria-haspopup="dialog" title="Zgłoś problem" aria-label="Zgłoś problem"><i class="ti ti-message-2" aria-hidden="true"></i></button>
            <dialog class="exp-card exp-note-dialog" aria-label="Zgłoś problem">
                <label class="exp-field">Co jest nie tak?<textarea name="note" rows="4" maxlength="1000" required autofocus></textarea></label>
                <div class="exp-actions">
                    <button class="exp-btn" type="button" data-expense-cancel>Anuluj</button>
                    <button class="exp-btn primary" type="submit">Wyślij zgłoszenie</button>
                </div>
            </dialog>
        </form>
    @elseif($workflow === 'returned' && $invoice->owner_id === auth()->id())
        @isset($tab)<a class="exp-btn" href="{{ route('expenses.edit', $invoice) }}">Uzupełnij dane</a>@else<p>Uzupełnij dane i zapisz fakturę, aby wróciła do księgowości.</p>@endisset
    @endif
@endif
