<fieldset id="{{ $prefix }}_attendance_settings" style="border:0;padding:0;margin:18px 0">
    <legend class="mf-label">Etat i lista obecności</legend>
    <input type="hidden" name="attendance_settings_present" value="1">
    <div class="mf-row">
        <div class="mf-group"><label class="mf-label" for="{{ $prefix }}_employment_fraction">Wymiar etatu</label><select class="mf-input mf-select" id="{{ $prefix }}_employment_fraction" name="employment_fraction"><option value="full">Pełny etat — 8 godzin dziennie</option><option value="half">Pół etatu — 4 godziny dziennie</option></select></div>
        <div class="mf-group"><label class="mf-label" for="{{ $prefix }}_attendance_mode">Uzupełnianie listy</label><select class="mf-input mf-select" id="{{ $prefix }}_attendance_mode" name="attendance_mode"><option value="manual">Ręcznie przez pracownika</option><option value="automatic">Automatycznie</option></select></div>
    </div>
    <div class="mf-row">
        <div class="mf-group"><label class="mf-label" for="{{ $prefix }}_attendance_start_time">Początek pracy</label><input class="mf-input" type="time" id="{{ $prefix }}_attendance_start_time" name="attendance_start_time" value="08:00" required></div>
        <div class="mf-group"><label class="mf-label" for="{{ $prefix }}_attendance_effective_from">Ustawienia obowiązują od</label><input class="mf-input" type="date" id="{{ $prefix }}_attendance_effective_from" name="attendance_effective_from" value="{{ today('Europe/Warsaw')->toDateString() }}" required></div>
    </div>
    <small>Automatyczne wpisy obejmują dni robocze do dzisiaj. Uwzględniają święta oraz zaakceptowane urlopy i L4. Ręczne korekty pozostają zachowane.</small>
</fieldset>
