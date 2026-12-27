# Dyktowanie na serwerze

Dyktowanie używa MediaRecorder i dostępu do mikrofonu przez HTTPS. Rozpoznawanie
odbywa się w aplikacji przez whisper.cpp, bez SpeechRecognition przeglądarki,
klucza OpenAI ani przekazywania nagrań do zewnętrznego API.

Użytkownik klika mikrofon, nagrywa do 60 sekund i ponownie klika, aby zakończyć.
Po rozpoznaniu cały tekst jest wstawiany w miejscu kursora lub zaznaczenia.
Przejście do innego pola, ręczna zmiana, Escape lub zamknięcie strony anulują
sesję. Wynik nie nadpisuje ręcznych poprawek i nie wysyła formularza.

Przeglądarka wybiera obsługiwany format, m.in. WebM/Opus, MP4/AAC lub Ogg.
FFmpeg przekształca nagranie na mono PCM 16 kHz. Limit żądania wynosi 5 MiB.
Kontrola czasu działa również na serwerze, niezależnie od klienta.

## Prywatność i dostęp

Nagranie przejściowo trafia do bazy jako zaszyfrowana wartość. Kolejka zawiera
wyłącznie UUID rekordu. Dane są przypisane do użytkownika; publiczne formularze
ankiet otrzymują wygasający podpisany dostęp związany z sesją przeglądarki.
Niepodpisane żądania anonimowe są odrzucane.

Pliki tymczasowe mają prywatny katalog i są usuwane w finally oraz po błędzie
procesu. Audio w bazie jest usuwane po zakończeniu lub błędzie. Transkrypcja jest
zaszyfrowana i kasowana po odebraniu/anulowaniu przez klienta. Rekordy wygasają
po 15 minutach; worker uruchamia również okresowe sprzątanie. Nie loguj nagrań,
transkrypcji ani pełnego wyjścia konwertera.

Tryb tylko do odczytu i podgląd użytkownika nadal blokują operacje zapisujące.
Obowiązują limity żądań, jeden oczekujący rekord na tożsamość oraz wspólna
blokada pojedynczej transkrypcji na instancję aplikacji.

## Środowisko

Dockerfile.documents, Railpack i Nixpacks instalują FFmpeg oraz przypięty whisper.cpp
v1.9.6 z wielojęzycznym modelem base. Skrypt deploy/install-dictation.sh
weryfikuje commit źródeł i SHA-256 modelu. Pliki trafiają do .runtime/dictation,
poza publicznym katalogiem i repozytorium.

Kolejka dictation jest obsługiwana osobno, aby rozpoznawanie mowy nie blokowało
odbioru poczty, przygotowywania dokumentów i przypomnień. Model jest ładowany
tylko na czas transkrypcji. CPU i RAM są rozliczane przez hosting.
Połączenie kolejki dictation zawsze używa bazy, również przy domyślnym sync.
Okno ponownego pobrania zadania (210 s) przekracza timeout workera (170 s).
Usługi z własną komendą WWW mogą uruchamiać ją przez
bash deploy/with-dictation.sh php artisan serve (...), zachowując istniejący
bootstrap i dodając jedynie worker dyktowania. TPED korzysta z tego wariantu.

Zmienne opcjonalne: DICTATION_ENABLED, DICTATION_BINARY, DICTATION_MODEL,
DICTATION_FFMPEG oraz DICTATION_FFPROBE. Standardowe wdrożenie nie wymaga ich
uzupełniania. Ustawienie DICTATION_ENABLED=false wyłącza funkcję.

Weryfikacja: php artisan dictation:check. Z syntetycznym nagraniem testowym:
php artisan dictation:check /tmp/test.webm --expect=klient.
CI sprawdza realne rozpoznawanie syntetycznej polskiej wypowiedzi w WebM i MP4.
Nie dodawaj prawdziwych nagrań klientów do testów ani repozytorium.
