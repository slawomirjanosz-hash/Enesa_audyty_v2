<div class="exp-field" data-expense-step>
    <span>Dodaj zdjęcie lub PDF (opcjonalnie)</span>
    <div class="exp-actions">
        <label class="exp-btn"><i class="ti ti-camera" aria-hidden="true"></i> Zrób zdjęcie<input class="exp-file-input" type="file" name="attachments[]" accept="image/jpeg,image/png,image/webp" capture="environment" data-expense-file></label>
        <label class="exp-btn"><i class="ti ti-photo" aria-hidden="true"></i> Wybierz pliki<input class="exp-file-input" type="file" name="attachments[]" accept="image/jpeg,image/png,image/webp,application/pdf" multiple data-expense-file></label>
    </div>
    <small>Zdjęcia JPG, PNG, WebP lub PDF. Do 10 plików po 10 MB.</small>
    <span data-expense-file-names aria-live="polite"></span>
</div>
