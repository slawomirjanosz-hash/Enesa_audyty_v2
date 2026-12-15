@if(app(\App\Services\InternalChatAccess::class)->eligible(auth()->user()))
<link rel="stylesheet" href="{{ asset('css/internal-chat.css') }}?v=1">
<div id="internal-chat" data-base="{{ url('/internal-chat') }}" data-readonly="{{ auth()->user()->hasFullReadOnlyAccess() || session()->has('support_user_preview') ? '1' : '0' }}">
    <button type="button" class="ic-launch" aria-label="Otwórz czat" aria-expanded="false" aria-controls="ic-panel" title="Czat między użytkownikami"><i class="ti ti-messages" aria-hidden="true"></i><span data-ic-badge hidden></span></button>
    <section id="ic-panel" aria-label="Czat między użytkownikami" hidden>
        <header class="ic-header"><button type="button" data-ic-back class="ic-icon" aria-label="Wróć do rozmów" hidden><i class="ti ti-arrow-left"></i></button><h2 data-ic-title>Czat</h2><button type="button" data-ic-new class="ic-icon" aria-label="Nowa rozmowa" title="Nowa rozmowa"><i class="ti ti-message-plus"></i></button><button type="button" data-ic-close class="ic-icon" aria-label="Zamknij czat"><i class="ti ti-x"></i></button></header>
        <div data-ic-error role="status" class="ic-error" hidden></div>
        <div data-ic-list class="ic-list"></div>
        <div data-ic-users hidden><label class="ic-search">Do kogo chcesz napisać?<input type="search" data-ic-search placeholder="Szukaj użytkownika" autocomplete="off"></label><p data-ic-recipient-note class="ic-note"></p><div data-ic-people class="ic-list"></div></div>
        <div data-ic-thread hidden>
            <a data-ic-context class="ic-context" hidden></a>
            <button type="button" data-ic-older class="btn-secondary ic-older" hidden>Wcześniejsze wiadomości</button>
            <div data-ic-messages class="ic-messages" aria-label="Wiadomości"></div>
            <form data-ic-form class="ic-compose">
                <label class="ic-sr" for="ic-body">Wiadomość</label><textarea id="ic-body" rows="3" maxlength="5000" required placeholder="Napisz wiadomość…"></textarea>
                <div class="ic-compose-actions"><label><input type="checkbox" data-ic-mail> Powiadom także mailem</label><button type="submit" class="btn-primary"><i class="ti ti-send"></i> Wyślij</button></div>
                <p class="ic-note">✓ Wysłano · <span class="ic-read">✓✓ Odczytano</span>. Mail zawiera powiadomienie i link do rozmowy.</p>
            </form>
            <p data-ic-blocked class="ic-note" hidden>Nie można wysłać wiadomości. Sprawdź aktywność odbiorcy i dostęp do zadania.</p>
        </div>
    </section>
</div>
<script src="{{ asset('js/internal-chat.js') }}?v=1" defer></script>
@endif
