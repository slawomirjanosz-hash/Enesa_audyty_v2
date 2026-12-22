<fieldset class="o-card" data-survey-question style="box-shadow:none;background:#fafbf9;margin:12px 0">
    <legend>Pytanie</legend>
    <label>Treść pytania<input name="questions[{{ $index }}][label]" value="{{ $q['label'] ?? '' }}" maxlength="500"></label>
    <div class="o-grid"><label>Rodzaj odpowiedzi<select name="questions[{{ $index }}][type]">@foreach($types as $key => $label)<option value="{{ $key }}" @selected(($q['type'] ?? 'long') === $key)>{{ $label }}</option>@endforeach</select></label>
    <label>Podpowiedź dla odbiorcy<input name="questions[{{ $index }}][help]" value="{{ $q['help'] ?? '' }}" maxlength="1000"></label></div>
    <label>Opcje wyboru — każda w osobnym wierszu<textarea name="questions[{{ $index }}][options]" rows="3" placeholder="Wypełnij tylko przy pytaniu typu wybór">{{ is_array($q['options'] ?? null) ? implode("\n", $q['options']) : ($q['options'] ?? '') }}</textarea></label>
    <div class="o-actions"><label class="o-check"><input type="checkbox" name="questions[{{ $index }}][required]" value="1" @checked($q['required'] ?? true)> Odpowiedź wymagana</label><label class="o-check"><input type="checkbox" name="questions[{{ $index }}][remove]" value="1"> Usuń to pytanie przy zapisie</label></div>
</fieldset>
