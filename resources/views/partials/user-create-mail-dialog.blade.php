<dialog id="create-user-mail-dialog" aria-labelledby="create-user-mail-title" style="position:fixed;inset:0;margin:auto;border:0;border-radius:14px;padding:28px;max-width:480px;width:calc(100% - 48px);max-height:90vh;overflow:auto;box-sizing:border-box;color:inherit;font:inherit">
<h2 id="create-user-mail-title" style="margin-top:0">Wysłać dane logowania?</h2>
<p style="font-size:13px;line-height:1.5;margin:12px 0;overflow-wrap:anywhere">Po utworzeniu konta wysłać na adres <strong id="create-user-mail-recipient"></strong> wiadomość z informacją o nowym koncie, loginem i hasłem?</p>
<div style="display:flex;flex-direction:column;gap:10px;margin-top:20px">
<button type="button" class="{{ $primaryButtonClass ?? 'btn-primary' }}" style="justify-content:center;min-height:40px" data-create-user-mail="1">Utwórz i wyślij dane</button>
<button type="button" class="{{ $primaryButtonClass ?? 'btn-primary' }}" style="justify-content:center;min-height:40px" data-create-user-mail="0">Utwórz bez maila</button>
<button type="button" class="{{ $secondaryButtonClass ?? 'btn-sm' }}" style="justify-content:center;min-height:40px" id="create-user-mail-cancel">Wróć do formularza</button>
</div></dialog>
