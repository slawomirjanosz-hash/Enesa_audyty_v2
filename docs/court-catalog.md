# Katalog sądów i podpowiedzi postępowań

Podpowiedzi korzystają wyłącznie z lokalnego, wersjonowanego pliku resources/data/orders/court-catalog.json. Wpisywanie w formularzu nie wysyła zapytań do zewnętrznych usług. Baza zawiera 377 sądów powszechnych z wykazu Ministerstwa Sprawiedliwości, 16 WSA, NSA, Sąd Najwyższy i 9 sądów wojskowych. Nie zawiera wydziałów jako osobnych sądów. Podpowiedź nie ustala właściwości sądu; pole pozostaje zwykłym tekstem i umożliwia własną nazwę lub dopisanie wydziału.

## Źródła

- MS / dane.gov.pl: https://dane.gov.pl/pl/dataset/985,lista-sadow-powszechnych — lista nazw z 11.03.2026 (zasób 1400113), dane teleadresowe z 31.07.2026 (2360934); licencja CC0 1.0 wg metadanych zbioru.
- NSA: https://nsa.gov.pl/sadownictwo-administracyjne/2-sadownictwo-administracyjne/wojewodzkie-sady-administracyjne/
- SN: https://www.sn.pl/pl/kontakt/dane-teleadresowe
- Sądy wojskowe: M.P. 2024 poz. 1040, punkt II.4: https://eli.gov.pl/api/acts/MP/2024/1040/text/O/M20241040.pdf

Daty pobrania, oryginalne odnośniki, SHA256 plików MS i jawne korekty różnic między wykazem nazw a arkuszem adresowym zapisano w metadata JSON. Nazwy sądów powszechnych są zgodne z oficjalnym CSV; arkusz adresowy służy do określenia miejscowości i apelacji. Priorytet obejmuje Gliwice, następnie pozostałe sądy apelacji katowickiej oraz WSA w Gliwicach, potem inne lokalizacje. Ranking stosowany jest dopiero po odfiltrowaniu wyników pasujących do zapytania. Wpisanie Warszawa nie dodaje wyników z Gliwic.

## Aktualizacja

Pobrać aktualne zasoby zbioru 985 z https://api.dane.gov.pl/datasets/985/resources, porównać pełny wykaz nazw z danymi adresowymi, uzupełnić źródła i daty w JSON. Zachować nazwy i miasta, usunąć duplikaty budynków, sprawdzić różnice pisowni. Nie pobierać katalogu podczas wpisywania ani przy każdym żądaniu WWW. Zweryfikować kompletność i podpowiedzi testami CourtCatalogTest oraz ProceedingOptionsTest. Własne nazwy zapisane w sprawach pozostają bez zmian.

Rodzaje postępowań to pomocniczy słownik typowych nazw, z upadłością i restrukturyzacją na początku. To nie jest zamknięty urzędowy rejestr ani automatyczna kwalifikacja sprawy; wartości można dopisywać ręcznie.
