<!DOCTYPE html><html lang="pl"><head><meta charset="UTF-8"><style>
body{font-family:dejavusans;font-size:10pt;line-height:1.25;color:#202b33}h1{font-size:16pt;text-align:center;margin:0 0 5mm}h2{font-size:10pt;margin:3mm 0 1mm}p{margin:0 0 2mm}.meta{font-size:8pt;color:#666;text-align:right;margin-bottom:4mm}.parties{width:100%;border-collapse:collapse;margin-bottom:3mm}.parties td{width:50%;vertical-align:top;padding:3mm;border:1px solid #d5d9db}.signatures{width:100%;margin-top:7mm}.signatures td{width:50%;vertical-align:top;padding-right:6mm;font-size:9pt}.muted{color:#666;font-size:8pt}
</style></head><body>
<div class="meta">{{ $issuer->name }} · Sporządzono {{ now()->format('d.m.Y') }}</div>
<h1>UMOWA O ZACHOWANIU POUFNOŚCI</h1>
<p>Umowa pomiędzy następującymi Stronami, zawarta w dniu złożenia ostatniego podpisu:</p>
<table class="parties"><tr>
@foreach([$issuer, $company] as $party)<td><strong>{{ $party->name }}</strong><br>
{{ $party->address ?: 'Adres: ........................................................' }}<br>
{{ trim(($party->postcode ?? '').' '.($party->city ?? '')) ?: 'Kod i miejscowość: ........................................' }}<br>
NIP: {{ $party->nip ?: '........................................................' }}<br>
Reprezentant: ....................................................</td>@endforeach
</tr></table>
<h2>§ 1. Cel i informacje poufne</h2>
<p>@if($projectName)Informacje mogą być wykorzystywane wyłącznie do realizacji projektu: <strong>{{ $projectName }}</strong>.@else Informacje mogą być wykorzystywane wyłącznie do realizacji konkretnego projektu uzgodnionego przez Strony w odrębnej umowie, zleceniu lub specyfikacji.@endif Wykorzystanie ich w innym projekcie lub w innym celu wymaga odrębnej pisemnej zgody Strony przekazującej informacje.</p>
<p>Poufne są niepubliczne informacje przekazywane w związku z projektem, w szczególności dane techniczne, handlowe, finansowe i organizacyjne, dokumentacja, rysunki, modele, oferty, pliki oraz kopie i opracowania tych materiałów, niezależnie od formy przekazania.</p>
<h2>§ 2. Ochrona i zakaz udostępniania</h2>
<p>Każda Strona chroni otrzymane informacje z należytą starannością przed dostępem osób nieuprawnionych. Dostęp wewnątrz Strony mają wyłącznie osoby niezbędne do realizacji projektu, związane obowiązkiem poufności. Strona odpowiada za ich działania jak za własne.</p>
<p>Nie wolno przekazywać informacji osobom trzecim, innym firmom ani podwykonawcom bez uprzedniej pisemnej zgody Strony przekazującej. Zgoda nie zwalnia z zapewnienia równoważnej ochrony informacji. Nie wolno ich publikować, sprzedawać ani wykorzystywać na własne potrzeby niezwiązane z projektem.</p>
<h2>§ 3. Wyłączenia</h2>
<p>Obowiązek nie obejmuje informacji, co do których odbiorca wykaże, że są publicznie dostępne bez naruszenia obowiązku poufności, były wcześniej legalnie znane, zostały niezależnie opracowane lub zgodnie z prawem uzyskane od uprawnionego podmiotu. Gdy ujawnienia wymaga prawo lub uprawniony organ, ujawnia się tylko niezbędny zakres, powiadamiając drugą Stronę, o ile prawo tego nie zabrania. Umowa nie ogranicza ujawnień chronionych prawem.</p>
<h2>§ 4. Zakończenie współpracy i naruszenia</h2>
<p>Po zakończeniu projektu lub na żądanie Strony przekazującej odbiorca zaprzestaje wykorzystywania informacji oraz bez zbędnej zwłoki zwraca je lub usuwa wraz z kopiami. Dopuszczalne jest zachowanie kopii wymaganych prawem i technicznych kopii zapasowych do czasu ich planowego nadpisania; nadal podlegają one poufności i nie mogą służyć innym celom. O naruszeniu lub utracie informacji należy niezwłocznie powiadomić drugą Stronę i ograniczyć skutki zdarzenia.</p>
<h2>§ 5. Czas obowiązywania i postanowienia końcowe</h2>
<p>Obowiązek poufności trwa także po zakończeniu projektu, dopóki informacje zachowują poufny charakter. Przekazanie materiałów nie przenosi praw własności intelektualnej ani nie udziela uprawnień poza zakresem niezbędnym do realizacji projektu. Za naruszenie Strony odpowiadają na zasadach ogólnych. Stosuje się prawo polskie; zmiany i zgody wymagają formy pisemnej. Umowa nie zastępuje wymaganej prawem odrębnej umowy powierzenia przetwarzania danych osobowych.</p>
<table class="signatures" style="page-break-inside:avoid"><tr>@foreach([$issuer, $company] as $party)<td><strong>{{ $party->name }}</strong><br><br>................................................................<br>Data i podpis osoby uprawnionej</td>@endforeach</tr></table>
</body></html>
