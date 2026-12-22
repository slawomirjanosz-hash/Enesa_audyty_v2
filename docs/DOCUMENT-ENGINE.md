# Centralny generator dokumentów

## Architektura i ponowne użycie

Rdzeń znajduje się w `app/Modules/DocumentEngine`: modele wersji, TemplateProcessor, walidacja danych, kolejka, konwerter PDF, kontrolery i widoki. Nie wywołuje AI ani SMTP. Integracja kancelarii znajduje się w `Orders/Services/OrderDocumentEngine.php`, `OrderDocumentAttachments.php` oraz definicjach Gate w OrderServiceProvider.

Przenosząc moduł do innego Laravel 12, zarejestruj DocumentEngineServiceProvider, skopiuj config/document-engine.php, wyłącznie migrację create_document_engine oraz zasoby CSS/JS. Zdefiniuj Gate: document-engine.use, document-templates.manage, generated-documents.view/manage. Dokument przechowuje neutralny subject_type/subject_id. Dostosuj nawigację widoków do aplikacji gospodarza. Migracja connect_order_documents i adapter Orders są specyficzne dla kancelarii.

## Treść i szablony

AI zwraca JSON zawierający dane stron i treść. Nie przekazuje HTML, stylów, rozmiarów czcionek ani poleceń konwertera. Adapter przypisuje dane do gotowych pól szablonu. Domyślne szablony mają A4, marginesy 25 mm, Times New Roman 12 pkt, interlinię 1,5, kontrolę wdów oraz numerację stron.

Pole tekstowe: `${title}`.

Powtarzalne akapity lub lista: w osobnych akapitach umieść `${body}`, `${body.text}`, `${/body}`. Styl i natywne numerowanie ustaw na środkowym akapicie. Typy: text, paragraphs, numbered_list, section, table. Section jest opcjonalnym fragmentem tekstu; pusta wartość usuwa cały blok.

Tabela: jeden wzorcowy wiersz z `${items.description}` i `${items.amount}`. Definicja pola:

```json
[{"name":"items","label":"Pozycje","type":"table","required":true,"columns":["description","amount"]}]
```

W Wordzie ustaw powtarzanie nagłówka tabeli, stałe szerokości mieszczące się w obszarze tekstu i naturalne przepływanie wierszy między stronami. Logo osadź w nagłówku jako obraz. Nagłówki, stopki, listy i pola PAGE/NUMPAGES pozostają natywnymi elementami DOCX.

Administrator pobiera i edytuje DOCX w Wordzie, następnie dodaje nową wersję z panelu. Dotychczasowe szablony i dokumenty nie są nadpisywane. Wyłączenie szablonu blokuje nowe wersje dokumentów, zachowuje dostęp do historii. Konwerter nie naprawi dowolnego błędnego układu wprowadzonego przez autora szablonu: przed użyciem nowego wzoru trzeba sprawdzić krótką i długą treść w PDF.

## Bezpieczeństwo i zatwierdzenie

Pliki są przechowywane na prywatnym dysku; nigdy nie używaj dysku public. Pobieranie i podgląd przechodzą przez uwierzytelniony kontroler i uprawnienia do sprawy. Kontroler nie przyjmuje ścieżek plików. Szablony są limitowane, sprawdzane jako DOCX, bez makr, obiektów OLE i zewnętrznych relacji. Dane tekstowe są escapowane.

Każda wersja ma zapisany szablon, dane wejściowe, autora, sumy SHA-256 obu plików i oddzielne zatwierdzenie. Zatwierdzanie wymaga kompletnej aktualnej wersji, gotowego DOCX/PDF i jawnego potwierdzenia użytkownika. Dodanie wersji nie przenosi zatwierdzenia. Wysyłka ponownie sprawdza aktualność, integralność, uprawnienia pracownika i powiązanie ze sprawą. AI ani generowanie nie wysyłają wiadomości.

Szkic z brakami może powstać do pracy redakcyjnej, ale nie może być zatwierdzony ani wysłany jako załącznik. Wszystkie wymagane pola, komórki wymaganych tabel i znaczniki BRAK DANYCH są sprawdzane.

## Railway i Docker

Istniejące wdrożenia Nixpacks dostają libreoffice-writer przez nixpacks.toml. Nie trzeba zmieniać działającego mechanizmu poczty. Alternatywny pełny obraz aplikacji jest w Dockerfile.documents; w Railway ustaw Config File Path na railway.documents.toml dla web i workera. Sprawdź najpierw budowę na środowisku testowym.

Wymagane zmienne:

- DOCUMENT_ENGINE_DISK: prywatny dysk współdzielony przez web i worker (np. s3). Domyślnie ORDERS_DOCUMENT_DISK.
- LIBREOFFICE_BINARY: domyślnie libreoffice.
- DOCUMENT_ENGINE_QUEUE: domyślnie orders.
- Istniejące ustawienia bazy, dysku, APP_KEY, kolejki i AI pozostają w środowisku aplikacji.

Uruchom migracje oraz `php artisan document-engine:install-templates`. Profil law robi to przy starcie web. Worker nie uruchamia migracji samodzielnie. Instalacja nie nadpisuje szablonów administratora. Konwersja korzysta z osobnego katalogu roboczego i profilu LibreOffice dla każdego dokumentu, ma limit czasu i usuwa pliki tymczasowe.

Obraz zawiera Liberation Serif (zamiennik o metryce Times New Roman), Carlito i DejaVu. DOCX wskazuje Times New Roman; aby PDF używał dokładnie Microsoft Times New Roman, administrator musi dostarczyć legalnie posiadane pliki czcionek w obrazie lub wolumenie oraz odświeżyć fc-cache. Nie pobieramy ani nie dołączamy cudzych czcionek bez licencji.

## Weryfikacja

`php artisan test --filter=DocumentEngineTest` sprawdza szablony, krótką/długą treść, natywne listy, wielowierszowe tabele, wersjonowanie, kompletność, uprawnienia i integralność plików. Test real document converter wykonuje rzeczywistą konwersję przez LibreOffice oraz pdfinfo/pdftotext: sprawdza wielostronicowy dokument, ostatni wiersz i brak stron zawierających tylko nagłówek/stopkę. CI instaluje wymagane narzędzia i uruchamia ten test z REQUIRE_DOCUMENT_CONVERTER=1, więc brak konwertera nie może ukryć błędu przez pominięcie testu.
