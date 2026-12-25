# System zarządzania firmą

Aplikacja Laravel wspierająca obsługę klientów i dostawców, CRM, oferty, audyty, projekty, harmonogramy Gantta, finanse, zapotrzebowania, dokumenty i strefę klienta. Widoczność modułów można ustawić osobno dla każdego wdrożenia w `Ustawienia → Dane firmy`.

## Wymagania

- PHP 8.2 lub nowszy z rozszerzeniami GD i ZIP
- Composer 2
- Node.js i npm
- MySQL/MariaDB w środowisku produkcyjnym; testy używają SQLite

## Uruchomienie lokalne

```bash
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate
npm ci
npm run build
php artisan serve
```

Na Windows plik `.env.example` można również skopiować ręcznie. Dane pierwszego administratora należy utworzyć odpowiednim seederem lub w istniejącym procesie administracyjnym.

## Kontrola jakości

```bash
php artisan test
npm run build
composer audit --locked --no-dev
npm audit
```

Testy funkcjonalne obejmują uprawnienia, moduły aplikacji, klientów, dostawców, projekty, finanse, import Excela i Gantta.

## Konfiguracja środowiska

Najważniejsze zmienne znajdują się w `.env.example`. W produkcji należy ustawić co najmniej:

- `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` i `APP_KEY`
- połączenie `DB_*`
- `MAIL_MAILER`, `MAIL_FROM_*`, `ADMIN_EMAIL` i klucz wybranego dostawcy poczty
- `SUPERADMIN_EMAIL` i tajne `SUPERADMIN_PASSWORD` dla konta tworzonego automatycznie podczas pierwszej migracji; bez ustawionego hasła konto nie jest tworzone
- `PUBLIC_SURVEY_URL`, jeśli publiczne formularze mają korzystać z innej domeny
- `APP_TIMEZONE=Europe/Warsaw`

Nie należy przechowywać prawdziwych kluczy ani haseł w repozytorium.

## Railway

Railway korzysta z `railpack.json` i automatycznego dostawcy PHP. Railpack instaluje rozszerzenia wymagane w `composer.json`, zależności PHP i Node oraz buduje zasoby Vite. Przy starcie aplikacja tworzy dowiązanie storage, wykonuje migracje i bezpieczny seeder superadmina.

Przypomnienia o zaległych zadaniach korzystają z harmonogramu Laravel. Na Railway trzeba dodać osobny Cron Job uruchamiany co minutę:

```bash
php artisan schedule:run
```

Harmonogram aplikacji sam wysyła przypomnienia codziennie o 08:00 czasu `Europe/Warsaw`. Obecne wiadomości e-mail są wysyłane synchronicznie, więc osobny worker kolejki nie jest wymagany.

## Struktura modułów

- `CompanySettings::enabled_modules` steruje dostępnością modułów całego wdrożenia.
- Dostęp pracowników do klientów i dokumentów jest ograniczany przez `AuditorAccessService` i polityki Laravel.
- Klienci korzystają wyłącznie ze strefy klienta; trasy pracowników są chronione middleware `staff.role`.
- Dostawcy są oddzieleni od klientów przez `companies.company_type`.
- Projekt może być wewnętrzny (`company_id = null`) albo przypisany do klienta.

## Dalsza rozbudowa

Największe starsze widoki i kontrolery zawierają nadal dużo kodu w pojedynczych plikach. Nowe funkcje warto dodawać jako osobne serwisy, Form Requesty i komponenty Blade/Livewire zamiast rozszerzać szczególnie `OfferController`, `companies/show.blade.php`, `offers/edit.blade.php` i `crm/index.blade.php`.

Globalna kontrola Laravel Pint nie jest jeszcze częścią CI, ponieważ starsze pliki wymagają osobnego, mechanicznego uporządkowania formatowania. Taką zmianę najlepiej wykonać w oddzielnym commicie, bez łączenia jej z rozwojem funkcji.

## Zlecenia — uproszczona obsługa poczty

W „Zlecenia → Ustawienia poczty” wybierz skrzynkę, ustaw „Od” i opcjonalnie „Do”, a następnie „Zapisz zakres i pobierz”. Bez daty początkowej import nie działa. Obie daty obejmują cały dzień w strefie Europe/Warsaw. Puste „Do” pozwala odbierać przyszłe odpowiedzi; zaznaczenie automatycznego odbioru uruchamia pobieranie co minutę. Pobierani są wyłącznie nadawcy z aktywnych reguł. Stan przeczytania wiadomości pozostaje bez zmian.

AI zapisuje krótkie podsumowanie i maksymalnie pięć wskazówek, bez tworzenia zadań. Przy kompletnych danych automatycznie zleca przygotowanie jednego projektu Word dla zlecenia. Istotne braki zbiera w jednej edytowalnej prośbie do klienta. Wiadomość wysyła dopiero pracownik. Projekty dokumentów wymagają sprawdzenia; treści załączników nie są obecnie analizowane. Zadania ręczne, ankiety, czas pracy i rozliczenia pozostają w zwijanych sekcjach.

„Usuń zlecenie” usuwa je z aktywnych widoków, zachowując dokumenty i historię w zapleczu. Ten sam już pobrany mail nie tworzy go ponownie. Usunięte zlecenie nie udostępnia dokumentów ani ankiet i nie uruchamia nowych wysyłek z kolejki.

Administracyjny reset jednej instalacji: `php artisan orders:reset-workspace` pokazuje liczbę aktywnych zleceń bez zmian danych. `php artisan orders:reset-workspace --confirm=domena-tej-instalacji` działa tylko dla profilu kancelarii i zgodnej domeny APP_URL. Najpierw zapisuje zaszyfrowaną kopię danych zleceń do prywatnego dysku dokumentów (`legal-orders-backups/*.json.enc`), potem archiwizuje aktywne zlecenia i pozwala ponownie pobrać ich maile. Zachowuje klientów, użytkowników, konfigurację skrzynek i reguły. Pozostawia import i analizę AI wyłączone oraz czyści zakresy dat. Po resecie administrator ustawia zakres i ponownie włącza analizę. Odtworzenie kopii wymaga zachowania klucza APP_KEY tej instalacji oraz prywatnych plików dokumentów.
## Wzory kancelarii w generatorze

Szablony firmowe są wersjonowanymi plikami DOCX w istniejącej bibliotece `Generator dokumentów → Szablony`, przechowywanymi na prywatnym dysku danej instalacji. Pliki referencyjne klientów i branding firmy nie należą do wspólnego repozytorium. Przykładowe dokumenty źródłowe (np. urzędowe obwieszczenie PDF) nie są wzorami do generowania i nie mogą automatycznie stawać się załącznikami innych spraw.

Na karcie zlecenia można wskazać aktualną wersję wzoru albo pozostawić dobór do sprawy. AI widzi nazwy i opisy pól dostępnych wzorów oraz źródła tej sprawy. Uzupełnia tylko pola typu `text`; stała treść, logo, style i numeracja pochodzą z DOCX. Do automatycznego doboru nie trafiają dwa ogólne szablony początkowe ani wzory wyłączone. Gdy żaden wzór nie pasuje, nadal działa dotychczasowe tworzenie dokumentu ogólnego. Wybrany ręcznie wzór nie jest po cichu zastępowany innym.

Puste wymagane pola są oznaczane jako `[BRAK DANYCH: opis]` i blokują zatwierdzenie dokumentu w istniejącym generatorze. Uzupełnianie wzoru nie tworzy dodatkowych zadań ani automatycznego maila — w szczególności nie kieruje do klienta pytań o dane kancelarii lub aktualne stawki. Pracownik uzupełnia pola na karcie dokumentu i sprawdza jego treść oraz rzeczywiście dołączane załączniki.

Wzory importuje administrator przez istniejącą bibliotekę: DOCX z tokenami `${nazwa_pola}` oraz lista pól JSON (`name`, `label`, `type: text`, `required`). Każda poprawka jest kolejną wersją; istniejące pisma zachowują swój wzór i sumę kontrolną. Aktualność stałej treści prawnej pozostaje przedmiotem zatwierdzenia przez prowadzącego.
