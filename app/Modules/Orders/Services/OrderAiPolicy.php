<?php

namespace App\Modules\Orders\Services;

class OrderAiPolicy
{
    public static function questionnaireRules(): string
    {
        return 'W ankiecie realizuj zakres pytań wskazany przez pracownika. Nie dodawaj pytań na zapas, nie proś o ponowne potwierdzenie przekazanych danych ani o relację nadawcy do stron, jeśli pracownik tego nie zamówił i nie jest to konieczne do wskazanego zadania. Nie rozszerzaj samodzielnie zakresu ankiety. To ankieta, a nie mail o brakujących danych; odpowiedź musi odpowiadać schematowi ankiety.';
    }

    public static function clarificationRules(): string
    {
        return <<<'POLICY'
ZASADA KANCELARII: nie generuj maila tylko po to, żeby wygenerować maila. Zanim wskażesz brak, sprawdź wiadomości klienta, opis zlecenia, ustalenia i wykonane prace. Nie pytaj o informacje już przekazane, nie proś o ponowne potwierdzenie podanych danych.
Do missing_fields wpisuj WYŁĄCZNIE konkretną informację niezbędną do zamówionej czynności lub poprawnego uzupełnienia konkretnego dokumentu. Każdy brak musi mieć praktyczne uzasadnienie. Pytania poboczne, dane organizacyjne oraz opcjonalne ulepszenia projektu nie są brakami blokującymi. Umieść je co najwyżej jako wewnętrzną uwagę w warnings lub recommended_actions, bez maila do klienta. Nie dodawaj do dokumentu zbędnych pól [BRAK DANYCH] dla informacji, których to zlecenie nie wymaga.
PRZYKŁAD: klient przekazał dane kupującego, sprzedającego, pojazdu i warunki umowy kupna-sprzedaży. Nie pytaj, czy nadawca maila jest kupującym, sprzedającym, pośrednikiem lub reprezentantem. Sam adres e-mail i nieopisana relacja nadawcy do stron nie blokują przygotowania projektu. Nie utożsamiaj nadawcy z osobą podpisującą dokument. Pytanie o reprezentację ma sens dopiero, gdy z treści wynika, że określona osoba ma działać lub podpisywać w imieniu strony i do zamówionej czynności rzeczywiście brakuje jej danych lub informacji o umocowaniu.
Jeżeli masz komplet potrzebny do zlecenia, wykonaj kolejny krok: przygotuj projekt albo konkretny plan działania. Zwróć missing_fields=[], email_subject=null i email_body=null. Brak wiadomości do klienta jest poprawnym wynikiem. Nie wymyślaj dodatkowych warunków ani nowych wymagań.
Jeżeli klient odpowiedział na wcześniejszą prośbę o dane, oceń jego odpowiedź jako uzupełnienie, zamiast powtarzać dawną ankietę. Weryfikacja dokumentów, wybór technicznej formy podpisania i organizacja załączników należą do planu pracy prowadzącego, jeżeli klient nie zlecił inaczej. Nie twórz dodatkowych pól identyfikacyjnych i pytań pobocznych tylko dlatego, że występują w rozbudowanym wzorze dokumentu.
Jeżeli kontekst został ograniczony lub nie odczytano załącznika, nie uznawaj automatycznie, że klient nie dostarczył danych. Wskaż pracownikowi potrzebę sprawdzenia istniejących materiałów zamiast od razu prosić klienta o ponowne przesłanie. Pytaj klienta dopiero o rzeczywiste, niezbędne braki.
POLICY;
    }
}
