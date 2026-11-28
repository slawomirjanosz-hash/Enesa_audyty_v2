# Etat i miesięczne listy obecności

Ustawienia pracownika w sekcji „Etat i lista obecności” pozwalają wybrać pełny etat (8 godzin dziennie), pół etatu (4 godziny), uzupełnianie ręczne lub automatyczne, godzinę rozpoczęcia i datę obowiązywania. Te same pola HR znajdzie na miesięcznej liście wybranego pracownika. Zapis puli urlopowej pozostaje osobnym ustawieniem.

Ustawienia są zapisywane w okresach obowiązywania, dlatego zmiana od dzisiaj nie przelicza wcześniejszych okresów według nowego etatu. Świadomy wybór daty wstecznej pozwala uzupełnić wcześniejszy okres. Przed włączeniem automatyki należy sprawdzić datę oraz wcześniej zarejestrowane urlopy i L4.

Automatyczne wpisy obejmują poniedziałek–piątek, z pominięciem polskich świąt ustawowych, do bieżącego dnia w strefie Europe/Warsaw. Lista świąt obejmuje Wigilię od 2025 r., zgodnie z [ustawą o dniach wolnych od pracy](https://isap.sejm.gov.pl/isap.nsf/download.xsp/WDU20250000296/O/D20250296.pdf). Nie generujemy obecności na przyszłość. Zaakceptowane urlopy i zarejestrowane L4 zastępują godziny nieobecnością. Oczekujące i odrzucone wnioski nie zmieniają obecności. Ręczne wpisy i korekty są zachowywane; usunięty dzień jest oznaczany jako wyłączony z automatyki. Ręczne zapisanie tego dnia przywraca go na listę.

Dodatkowe dni wolne ustalane przez pracodawcę, w tym odbiór dnia wolnego, wprowadza się jako „Dzień wolny”. Układ obejmuje stałe godziny w jednym dniu; nocne zmiany przechodzące przez północ nie są obsługiwane przez ten model.

Kalendarz zawiera przycisk „Moja lista obecności” i wpisy z godzinami. Pracownik ma dostęp do własnych miesięcy; osoba z istniejącym uprawnieniem HR do zespołu może wybrać pracownika oraz wydrukować jego miesiąc lub wszystkie miesiące. Wydruk jest przygotowany na A4 i ma puste pola na podpisy. Kolejne miesiące pojawiają się automatycznie; wcześniejsze pozostają na tej samej liście.

Komenda `php artisan hr:sync-attendance --scheduled` jest uruchamiana przez istniejący proces `deploy/task-reminder-worker.sh`; wynik pomyślnego przebiegu jest buforowany przez pięć minut. Blokada zapobiega równoczesnemu uruchamianiu wielu kopii. Zapis ustawień oraz zmiana zatwierdzonych nieobecności uruchamiają synchronizację pracownika po zatwierdzeniu transakcji. Synchronizacja pomija nieaktywnych użytkowników i konta klientów. Nie włączamy automatyki domyślnie istniejącym pracownikom.
