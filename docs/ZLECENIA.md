# Zlecenia w Enesie
Jedna instalacja obsługuje jedną firmę. Wspólne konta, uprawnienia, klienci i dokumenty Enesy; zadania zleceń mają osobny zakres i nie trafiają do CRM, lejka, projektów ani audytów.

## Uruchomienie
Po instalacji zależności wykonaj migracje. W osobnej instalacji kancelarii ustaw ENESA_WORKSPACE_PROFILE=law i wykonaj php artisan orders:configure. Polecenie ustawia Dashboard i Zlecenia tylko przy braku wcześniejszego wyboru modułów. Kolejne uruchomienia zachowują ustawienia superadministratora, także pustą listę modułów.
Moduł można też włączyć samodzielnie w Ustawienia → Dane firmy → Moduły aplikacji.
Superadministrator korzysta ze wspólnego logowania Enesy i zakłada użytkowników. Rola lawyer jest szablonem podstawowych uprawnień; istniejące indywidualne uprawnienia nie są automatycznie nadpisywane.
Uprawnienia: orders.view, orders.create, orders.manage, orders.team.view, orders.billing, orders.settings. orders.team.view daje podgląd wszystkich zleceń. Bez niego widoczne są wyłącznie zlecenia prowadzone przez użytkownika lub przypisane do jego zespołu. Pracownik może prowadzić przypisane zadania; zmiana zespołu wymaga orders.manage. Konto klienta nie ma dostępu.

## Poczta i kolejki
Konfiguracja skrzynek i reguł: Zlecenia → Ustawienia poczty. „Dodaj skrzynkę” tworzy nowy adres; „Edytuj połączenie” zmienia wskazaną skrzynkę i zachowuje jej reguły oraz wiadomości. Puste pola loginu i hasła w edycji zachowują zapisane dane dostępowe. Każda skrzynka ma osobną listę reguł klientów z edycją i wstrzymaniem. Dodawanie reguły nie nadpisuje istniejącej reguły tego samego nadawcy. Analiza wiadomości (AI) ma osobną zakładkę i przycisk „Zapisz ustawienia analizy”. Wymagany dokładny adres nadawcy, klient oraz prowadzący.
ORDERS_REAL_MAIL=false blokuje rzeczywiste połączenia. Włączenie następuje świadomie przez konfigurację instalacji.
Worker: php artisan queue:work --queue=orders-mail,orders,default --tries=1 --timeout=300
W produkcji ustaw DB_QUEUE_RETRY_AFTER=360, aby czas ponownej rezerwacji był dłuższy niż timeout workera.
Scheduler: php artisan schedule:work. Na Railway usługa Zadania uruchamia kolejkę i scheduler, a usługa Kancelaria obsługuje WWW. Obie korzystają z prywatnego bucketu S3 przez ORDERS_DOCUMENT_DISK=s3.
Synchronizacja co minutę; ręcznie php artisan orders:sync-mail albo Pobierz teraz.
Odbiór używa PEEK i nie oznacza wiadomości jako przeczytanych. Deduplikacja jest trwała w bazie, osobna dla każdej skrzynki. Łączenie wątków używa Message-ID/References/In-Reply-To, a nie tematu. Nadawcy spoza reguł są ignorowani.
Nowe zlecenie ma propozycję zadania do oceny również bez AI. Anthropic/OpenAI po konfiguracji zmiennych środowiskowych i włączeniu analizy przygotowuje propozycje, które zatwierdza prowadzący. Nie wyznacza się terminów bez informacji z maila ani automatycznie terminów procesowych.
Treść wiadomości jest wyświetlana jako tekst. Nie wykonuje instrukcji z maili. Klucze, loginy i hasła są szyfrowane; komunikaty błędów nie zawierają odpowiedzi dostawców ani sekretów.
Wysyłka wyłącznie po kliknięciu Wyślij, z oryginalnej skrzynki, do nadawcy wybranej wiadomości. Wątek zostaje zachowany. Błąd nie ustawia sent_at. Brak automatycznej ponownej wysyłki po niepewnym wyniku SMTP; sprawdź folder wysłanych przed ponowieniem.

## Dokumenty i raporty
Prywatne pliki korzystają z tabeli documents Enesy i są dostępne przez kartę zlecenia. Nie pojawiają się w ogólnych listach dokumentów. Wersję i etap dokumentu podaje użytkownik; automatyczne porównywanie i generowanie szablonów to kolejny etap.
Rejestr czasu zapisuje rzeczywiste minuty oraz stawkę z chwili zapisu. Późniejsza zmiana stawki nie zmienia historii. Kwota uzgodniona zastępuje wyliczenie godzinowe. Aplikacja nie wystawia faktury.
Raport HTML do druku i PDF. Raport dla klienta pomija ocenę wewnętrzną, notatki, korespondencję, niezakończone zadania i niezatwierdzone dokumenty. Nie wpisuj poufnych notatek do pól opisu i końcowego podsumowania przeznaczonych dla klienta.
Zakończenie wymaga podsumowania i zamknięcia/anulowania otwartych zadań.
Sekcja Postępowania przechowuje sąd, sygnaturę, uczestników oraz identyfikator KRZ. Pobieranie prywatnych akt KRZ, generowanie pism i ich składanie nie jest jeszcze połączone. Można wgrywać pobrane dokumenty źródłowe.

## Stan zależności
Wersja wdrożeniowa ma zaktualizowane zależności PHP. composer audit --locked i npm audit --audit-level=low nie zgłaszają podatności. Wszystkie instalacje korzystają ze wspólnej gałęzi main. Moduły wybiera superadministrator w ustawieniach firmy; profil law nie blokuje innych modułów. Aktualizacja kodu nie zmienia zapisanego wyboru modułów.

## Weryfikacja
php artisan test --compact tests/Feature/LegalOrdersTest.php

Sprawdzenie lokalne 19.12.2026: 48 testów, 369 asercji (26 scenariuszy modułu i 22 regresje istniejących funkcji Enesy). Przez HTTP potwierdzono logowanie, dashboard, listę i kartę zlecenia, Moje zadania, konfigurację, raport HTML/PDF oraz wylogowanie. Rzeczywisty transport SMTP sprawdzono na lokalnym serwerze bez przekazywania poczty na zewnątrz. Automatyczna ocena wyglądu w przeglądarce została zablokowana przez narzędzie komputerowe.
Testy obejmują granice dostępu, wyłączenie modułu, sortowanie, przebieg zadania, rozliczenie, dokumenty i raporty, deduplikację i wątki poczty, awarię SMTP oraz analizę AI na kontrolowanych odpowiedziach HTTP.
Rzeczywiste IMAP/SMTP i płatne AI wymagają odrębnego sprawdzenia z danymi firmy. Nie wysyłamy testowych wiadomości do zewnętrznych odbiorców.

## Lokalny profil kancelarii
Uruchom URUCHOM-KANCELARIE.cmd. Osobna baza SQLite: storage/app/law-local.sqlite, ustawienia: .env.law-local. Dane logowania lokalnego są zapisane wyłącznie w storage/app/private/law-local-access.txt. Pliki te są pomijane przez Git.
Lokalna konfiguracja wyłącza rzeczywistą pocztę i AI. Dwa lokalne konta: superadministrator i pracownik. Dane przykładowego zlecenia można edytować i usuwać przez bazę lokalną; nie są publikowane.

## Railway — Kancelaria
Projekt: https://railway.com/project/454ba04a-07fa-4647-b7c4-cfcd2d1ff0d9
Aplikacja: https://kancelaria-production.up.railway.app
Kod: wspólne repozytorium Enesa_audyty_v2, gałąź main, tak jak INTROL i TOEN. Zmiany najpierw sprawdzamy w gałęzi roboczej; do main trafia przetestowany kod.
Usługi: Kancelaria (WWW), Zadania (kolejka orders/default i scheduler), Postgres oraz prywatny bucket dokumenty-kancelarii. Baza nie ma publicznego proxy TCP.
APP_KEY i SUPERADMIN_PASSWORD powstały bezpośrednio w zmiennych Railway, bez lokalnego zapisu. PostgreSQL i S3 są podłączone referencjami zmiennych Railway; worker dziedziczy APP_KEY z usługi WWW. Nie zmieniaj APP_KEY po zapisaniu danych pocztowych lub skonfigurowaniu Authenticatora.
Pierwsze logowanie: proximalumine@gmail.com; początkowe hasło znajduje się w zmiennej SUPERADMIN_PASSWORD usługi Kancelaria. Przy pierwszym logowaniu należy skonfigurować Authenticator. Kolejnych użytkowników tworzy superadministrator.
Produkcja nie uruchamia orders:local-init i nie zawiera lokalnych przykładowych klientów, zleceń ani kont pracowników.
Poczta rzeczywista i dostawcy AI są wyłączeni do czasu podania danych firmy. Wysyłka systemowych powiadomień e-mail wymaga osobnej konfiguracji mailera.
Weryfikacja po wdrożeniu: railway ssh --service Kancelaria -- php artisan orders:deployment-check --storage. Polecenie nie wyświetla sekretów; zapisuje i usuwa wyłącznie swój jednorazowy obiekt testowy w bucketcie.

## Konfiguracja AI na serwerze
Dostawca, model i klucz są odczytywane wyłącznie z konfiguracji serwera. Formularz udostępnia status i przełącznik analizy; nie przyjmuje kluczy ani modeli.
`ORDERS_AI_PROVIDER` (anthropic/openai, domyślnie anthropic), `ORDERS_AI_MODEL` (domyślnie ten sam model co skanowanie Enesy: claude-haiku-4-5-20251001), `ORDERS_AI_API_KEY` (opcjonalny osobny klucz).
Dla Anthropic brak osobnego klucza oznacza użycie istniejącego `ANTHROPIC_API_KEY` Enesy. Dla OpenAI należy podać osobny `ORDERS_AI_API_KEY` i odpowiedni model.
Po zmianie zmiennych odśwież cache konfiguracji i uruchom ponownie procesy kolejki. Samo ustawienie klucza nie włącza analizy: wymaga przełącznika w panelu. Dotychczasowe klucze w bazie nie są używane.

## Karta pracy i projekty AI
Karta zlecenia zaczyna się od następnego kroku, czytelnych kart zadań i korespondencji. Pełny formularz danych jest rozwijany osobno. Dokumenty, rejestr czasu, postępowania i historia zachowują dotychczasowe funkcje.

Analiza wiadomości może oznaczyć zadanie jako wymagające dokumentu. Takie zadanie automatycznie otrzymuje roboczy projekt; przy istniejących zadaniach prowadzący może użyć „Przygotuj projekt z AI”. Generowanie działa w kolejce `orders`, wymaga włączonego AI i ponownie sprawdza uprawnienia oraz stan sprawy. Nie zatwierdza ani nie kończy zadania.

Projekt powstaje na podstawie treści wiadomości, opisu zadania i danych tej sprawy. Zawartość załączników nie jest odczytywana. AI nie potwierdza kompletności prawnej projektu. Plik DOCX jest oznaczony jako projekt do weryfikacji, a brakujące dane jako `[BRAK DANYCH: …]`. Plik jest zapisywany na prywatnym dysku dokumentów i podlega uprawnieniom zlecenia. Kolejna wersja zachowuje poprzednie pliki.

Jeżeli brakuje danych, przy zadaniu pojawia się edytowalny szkic prośby o uzupełnienie. Adresat wynika wyłącznie z wiadomości źródłowej; model nie wybiera odbiorcy. Szkic nie jest wysyłany automatycznie. Przycisk wysyłki uruchamia istniejący mechanizm odpowiedzi w wątku, bez automatycznych załączników. Błędy AI i przekroczenie czasu pokazują możliwość ponowienia zamiast sugerować wykonanie zadania.


## Analiza braków i usuwanie zadań
Analiza wiadomości uwzględnia ograniczoną historię tego samego zlecenia (16 wiadomości, 25 zadań, 20 zdarzeń i dokumentów oraz 5 postępowań). Zawartość załączników nadal nie jest odczytywana. AI wskazuje brakujące dane, zalecane kroki i szkic prośby do klienta również przy zadaniach innych niż dokument. Szkic jest edytowalny, adresat pochodzi z wiadomości źródłowej, a wysyłka wymaga zatwierdzenia. Po odpowiedzi klienta następuje nowa analiza; ręczne ponowienie uwzględnia aktualny kontekst. Usuwanie zadania wymaga uprawnień prowadzącego i potwierdzenia, zachowuje godziny, dokumenty i historię. Usunięta propozycja AI nie jest odtwarzana przez powtórzenie tego samego wyniku analizy.


## Automatyczny odbiór
Scheduler zleca pobranie aktywnych skrzynek co minutę. Zadania IMAP trafiają do kolejki `orders-mail`, obsługiwanej osobnym procesem w usłudze Zadania, dzięki czemu generowanie projektów AI nie blokuje odbioru. Otwarta karta zlecenia sprawdza nowe zapisane wiadomości co 15 sekund i dopisuje je na górze korespondencji bez przeładowania formularzy. Odbiór respektuje aktywne reguły nadawców oraz identyfikatory wątku; wyłączone i usunięte skrzynki nie są pobierane.


## Zasada niezbędnych pytań
Wspólna polityka `OrderAiPolicy` obowiązuje analizę sprawy i generator dokumentów. AI sprawdza istniejące dane i pyta wyłącznie o istotne braki, które uniemożliwiają konkretną czynność. Nie pyta o rolę nadawcy maila, jeśli podano strony i warunki umowy, a nadawca nie został wskazany jako osoba podpisująca w czyimś imieniu. Przy komplecie danych system przygotowuje dalszą pracę bez maila o uzupełnienie. Kod odrzuca szkic maila, jeżeli lista braków jest pusta.


## Ankiety do zadań
Przy aktywnym zadaniu prowadzący wybiera „Przygotuj ankietę dla klienta”. Pytania można wpisać lub podyktować istniejącym mikrofonem (rozpoznawanie głosu przez przeglądarkę, bez archiwizacji nagrania). AI porządkuje pytania w kolejce; bez AI działa ręczne tworzenie pytań po jednym w wierszu. Przed publikacją pracownik poprawia pytania i typy odpowiedzi. Publikacja zapisuje zatwierdzony formularz i tworzy losowy link na 1–90 dni, domyślnie 14. Link można skopiować lub wyłączyć; nie jest automatycznie wysyłany. Jedna ankieta przyjmuje jedną odpowiedź; dla kolejnego odbiorcy należy utworzyć osobną. Publiczny formularz nie udostępnia sprawy, załączników ani zapisanych odpowiedzi. Tożsamość wypełniającego jest deklarowana, nie potwierdzana logowaniem. Wynik zapisuje się przy zadaniu i jako korespondencja w tej samej sprawie, z historią; jeśli AI jest włączone, uruchamiana jest analiza. Kontekst AI obejmuje do trzech ostatnich ankiet i do 1200 znaków każdej odpowiedzi; pełne odpowiedzi są dostępne pracownikowi w ankiecie. Zamknięcie sprawy/zadania, usunięcie zadania, wygaśnięcie lub wyłączenie linku blokuje publiczny dostęp.
