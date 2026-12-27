<div class="proceeding-picker" data-proceeding-picker data-options-url="{{ route('orders.proceeding-options') }}" data-kind="{{ $kind }}">
    <label for="{{ $id }}">{{ $label }}</label>
    <input id="{{ $id }}" name="{{ $name }}" value="{{ old($name) }}" maxlength="255" @required($required ?? false) autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="{{ $id }}-options" aria-describedby="{{ $id }}-hint" placeholder="{{ $placeholder }}">
    <div id="{{ $id }}-options" class="proceeding-options" role="listbox" aria-label="{{ $label }} — podpowiedzi" hidden></div>
    <small id="{{ $id }}-hint" class="proceeding-hint">{{ $kind === 'court' ? 'Szukaj po nazwie lub mieście. Gliwice i Śląsk na początku wyników.' : 'Wybierz z listy albo wpisz własny rodzaj postępowania.' }}</small>
    <span class="proceeding-status" role="status" aria-live="polite"></span>
</div>
