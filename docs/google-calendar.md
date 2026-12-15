# Google Calendar — konfiguracja wdrożenia

Integracja wysyła wyłącznie ręcznie wybrane własne zadania i spotkania do osobnego kalendarza Google. Nie pobiera prywatnych kalendarzy, list uczestników, notatek ani dokumentów. Wysyła tytuł, termin, oznaczenie wykonania i bezpośredni odsyłacz do konkretnego zadania w aplikacji. Wydarzenie zawiera link w opisie i w polu źródła Google. Link wymaga zalogowania; po logowaniu użytkownik wraca do zadania, a aplikacja ponownie sprawdza jego dostęp. Wpis z godziną ma umowną długość jednej godziny; bez godziny jest całodniowy. Zmiany w Google nie zmieniają programu.

## Google Cloud i Railway

1. Włącz Google Calendar API w projekcie Google Cloud.
2. Skonfiguruj Google Auth Platform (nazwa i marka dotyczą całego projektu). Dla osobnej marki każdej instalacji użyj osobnych projektów Google Cloud. Konta prywatne Gmail wymagają odbiorców External.
3. Utwórz klienta OAuth typu Web application. Źródła JavaScript pozostają puste.
4. Dodaj autoryzowany redirect URI, dokładnie `https://DOMENA_APLIKACJI/calendar/google/callback`. Dla ENESA: `https://app.enesa.pl/calendar/google/callback`; dla PRINŻ: `https://app.pri.cieszyn.pl/calendar/google/callback`.
5. W Railway, osobno w odpowiedniej usłudze aplikacji, ustaw:
   - `GOOGLE_CALENDAR_CLIENT_ID` — identyfikator klienta OAuth,
   - `GOOGLE_CALENDAR_CLIENT_SECRET` — sekret klienta,
   - `GOOGLE_CALENDAR_REDIRECT_URI` — identyczny adres jak w Google Cloud.
6. Wdróż usługę ponownie. Nie zapisuj sekretów w repozytorium ani na czacie. Klucz Google Maps nie ma związku z tą integracją.
7. W Google Auth Platform → Data Access dodaj wyłącznie `https://www.googleapis.com/auth/calendar.app.created`. W trybie Testing dodaj konta testowe; dla zwykłej pracy przejdź do Production i wykonaj wymagane przez Google kroki. W trybie External/Testing zgoda obejmująca ten zakres ma ograniczoną żywotność tokenu odświeżania (zwykle 7 dni).

## Użytkownik

Kalendarz → Google Calendar (także odsyłacz w Moim profilu) → Połącz z Google. Każdy pracownik zatwierdza własne konto. Przy tworzeniu i edycji zadań można zaznaczyć „Automatycznie dodaj do Google Calendar przypisanej osoby”. Opcja pozostaje widoczna, ale wyszarzona, dopóki przypisana osoba nie połączy swojego kalendarza; podpowiedź wyjaśnia brak połączenia. Wymaga terminu i dostępu odbiorcy do zadania. Uprawniona osoba zlecająca może w ten sposób wybrać synchronizację dla głównego wykonawcy. Niezaznaczenie opcji nie wyłącza istniejącej synchronizacji. Każdy wykonawca może niezależnie włączyć lub wyłączyć swój kalendarz przy istniejącym zadaniu — także otrzymanym od innej osoby i bez prawa edycji — przyciskiem „Synchronizuj” na tablicy, w CRM lub kalendarzu. Dostępny jest też dotychczasowy wybór miesięczny w Google Calendar. Kontrolki przy zadaniach zmieniają wyłącznie wybór bieżącego użytkownika. Kopia w Google jest usuwana po wyłączeniu synchronizacji, usunięciu wpisu lub utracie przydziału/uprawnień. Odłączenie usuwa dane dostępowe z aplikacji i próbuje unieważnić zgodę w Google; dotychczasowy kalendarz pozostaje na koncie Google i można go usunąć ręcznie. Ponowne połączenie tworzy nowy kalendarz i zachowuje lokalny wybór wpisów, a poprzedni kalendarz przestaje się aktualizować.

## Wykonywanie i bezpieczeństwo

`php artisan calendar:sync-google` synchronizuje połączenia. Railway uruchamia osobny nadzorowany proces `deploy/google-calendar-worker.sh` co 300 sekund, po migracjach. Nie zależy on od pętli przypomnień HR. Przy wdrożeniu korzystającym ze standardowego harmonogramu Laravel komenda jest również wpisana w `routes/console.php`; nie trzeba uruchamiać obu mechanizmów. Blokada na użytkownika chroni przed równoczesnym odświeżaniem tokenów.

Tokeny każdego użytkownika są zaszyfrowane Laravel APP_KEY i ukryte przy serializacji. APP_KEY musi być trwały; jego rotacja wymaga właściwego utrzymania poprzednich kluczy szyfrujących. OAuth korzysta ze stanu sesji, jego terminu ważności, związania z kontem i wersją sesji oraz PKCE. Błędy dostawcy nie są wypisywane z treścią/tokenami; po błędzie wybrane wpisy pozostają do ponowienia. Konta tylko do odczytu i podgląd serwisowy nie mogą autoryzować Google.

## Odbiór na prawdziwym koncie

Po ustawieniu OAuth: połącz testowego pracownika, wybierz jedno spotkanie, pozostaw drugie niewybrane, kliknij Synchronizuj teraz. Sprawdź osobny kalendarz na koncie i telefonie, zmianę terminu, wyłączenie synchronizacji i odłączenie. Automatyczne testy używają wyłącznie symulowanych odpowiedzi API; nie zastępują odbioru z rzeczywistymi danymi OAuth.
