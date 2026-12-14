@php
    $printBrand = $companySettings ?? new \App\Models\CompanySettings;
    $brandColor = $printBrand->primaryColor();
    $headerColor = $printBrand->documentHeaderColor();
@endphp
<!DOCTYPE html>
<html lang="pl">
<head>
<meta charset="UTF-8">
<style>
* { margin: 0; padding: 0; box-sizing: border-box; }

body {
    font-family: 'DejaVu Sans', Arial, sans-serif;
    font-size: 10pt;
    color: #1A1A1A;
    line-height: 1.5;
    background: #fff;
}

/* NAGŁÓWEK */
table { border-collapse: collapse; border-spacing: 0; }
th, td { margin: 0; }
.hdr-tbl { width: 100%; border-collapse: collapse; }
.hdr-tbl td { vertical-align: middle; }

.logo-sq {
    width: 48px; height: 48px;
    background: {{ $brandColor }};
    border-radius: 6px;
    color: #F5F0E8;
    font-size: 9pt;
    font-weight: bold;
    text-align: center;
    line-height: 1.2;
    padding-top: 11px;
    letter-spacing: .5px;
}
.brand-name { font-size: 16pt; font-weight: bold; color: {{ $brandColor }}; line-height: 1; }
.brand-sub  { font-size: 7.5pt; color: #888; margin-top: 3px; }

.doc-ref-num   { font-size: 9pt; font-weight: bold; color: {{ $brandColor }}; text-align: right; }
.doc-ref-dates { font-size: 8pt; color: #888; text-align: right; line-height: 1.9; margin-top: 3px; }

/* LINIA */
.header-spacing { height: 0; margin: 10px 0 20px; }

/* TYTUŁ */
.offer-title     { text-align: center; margin-bottom: 20px; }
.offer-title-main { font-size: 13pt; font-weight: bold; color: #1A1A1A; line-height: 1.4; }
.offer-title-sub  { font-size: 8.5pt; color: #888; margin-top: 4px; }

/* STRONY */
.party-accent { width: 5px; background: {{ $brandColor }}; padding: 0; }
.party-inner {
    background: #F9F7F4;
    border-top: 1px solid #E5E1D8;
    border-right: 1px solid #E5E1D8;
    border-bottom: 1px solid #E5E1D8;
    padding: 11px 13px;
    vertical-align: top;
}
.party-lbl  { font-size: 7.5pt; font-weight: bold; text-transform: none; color: #1A1A1A; margin-bottom: 5px; }
.party-name { font-size: 11pt; font-weight: bold; color: #1A1A1A; margin-bottom: 3px; line-height: 1.3; }
.party-det  { font-size: 8.5pt; color: #555; line-height: 1.75; }

/* SEKCJA LABEL */
.sec-hdr-tbl { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
.sec-lbl-text {
    font-size: 10pt; font-weight: bold; text-transform: none;
     color: {{ $brandColor }}; white-space: normal; line-height: 1.3;
    padding: 0 0 3px 0; width: 100%;
}
.sec-lbl-line { width: 0; padding: 0; }
.sec-block   { margin-bottom: 20px; }
.sec-header-with-intro { page-break-inside: avoid; }
.pricing-keep { page-break-inside: avoid; }
.sec-content { font-size: 9.5pt; line-height: 1.8; color: #1A1A1A; }
.sec-content ol, .sec-content ul { padding-left: 18px; }
.sec-content li { margin-bottom: 2px; }
.sec-content h2 { font-size: 12pt; line-height: 1.3; margin: 12px 0 6px; color: {{ $brandColor }}; }
.sec-content h3 { font-size: 10.5pt; line-height: 1.35; margin: 10px 0 5px; color: #1A1A1A; }
.sec-content table { width: 100%; border-collapse: collapse; margin: 10px 0; font-size: 8.8pt; page-break-inside: avoid; }
.sec-content th { padding: 6px 7px; text-align: left; font-size: 8pt; color: #1A1A1A; background: {{ $headerColor }}; border: 1px solid #E5E1D8; }
.sec-content td { padding: 6px 7px; vertical-align: top; border: 1px solid #E5E1D8; }

/* TABELA WYCENY */
.price-tbl { width: 100%; border-collapse: collapse; margin-bottom: 4px; font-size: 9pt; }
.price-tbl th {
    padding: 6px 8px; text-align: left; font-size: 7.5pt; font-weight: bold;
    text-transform: none; color: #1A1A1A;
    background: {{ $headerColor }}; border-bottom: 1.5px solid #E5E1D8;
}
.price-tbl th.r { text-align: right; }
.price-tbl th.c, .price-tbl td.c { text-align: center; }
.price-tbl td { padding: 7px 8px; font-size: 9pt; border-bottom: 1px solid #F0EDE6; color: #1A1A1A; vertical-align: middle; }
.price-tbl td.r { text-align: right; }
.price-tbl td.muted { color: #888; font-size: 8pt; }
.price-tbl tr:last-child td { border-bottom: none; }
.section-name-row td { background: {{ $headerColor }}; font-weight: bold; font-size: 8pt; color: #1A1A1A; padding: 5px 8px; }
.section-name-row .section-name-total { text-align: right; white-space: nowrap; }
.section-summary-row td { padding: 9px 8px; background: #F9F7F4; border-bottom: 1px solid #E5E1D8; }
.section-summary-row .section-summary-name { font-weight: bold; color: {{ $brandColor }}; }
.section-summary-row .section-summary-value { text-align: right; font-weight: bold; white-space: nowrap; }

/* DELEGACJE */
.deleg-outer { border: 1px solid #E5E1D8; background: #F9F7F4; border-radius: 6px; margin-bottom: 6px; overflow: hidden; }
.deleg-row-tbl { width: 100%; border-collapse: collapse; }
.deleg-row-tbl td { padding: 6px 12px; font-size: 9pt; border-bottom: 1px solid #F0EDE6; color: #555; }
.deleg-row-tbl td.r { text-align: right; }
.deleg-row-tbl tr:last-child td { border-bottom: none; font-weight: bold; color: #1A1A1A; }

/* PODSUMOWANIE */
.sum-tbl { width: 100%; border-collapse: collapse; margin-top: 12px; margin-bottom: 20px; font-size: 9.5pt; page-break-inside: avoid; }
.sum-tbl td { padding: 7px 11px; border-bottom: 1px solid #F0EDE6; }
.sum-tbl td.r { text-align: right; font-weight: 600; }
.sum-tbl td.muted { color: #555; }
.sum-total td {
    background: {{ $headerColor }}; color: #1A1A1A !important; font-size: 10pt;
    font-weight: bold; padding: 10px 11px; border-bottom: none;
}
.sum-total td.r { text-align: right; font-size: 11pt; font-weight: bold; }

/* TERMIN + WARUNKI */
.terms-tbl { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
.terms-cell { width: 50%; vertical-align: top; }
.terms-cell-l { padding-right: 10px; }
.terms-cell-r { padding-left: 10px; }

/* FOOTER */
.footer-spacing { height: 0; margin: 28px 0 14px; }
.footer-tbl { width: 100%; border-collapse: collapse; }
.footer-info { font-size: 8pt; color: #aaa; line-height: 1.8; vertical-align: bottom; }
.sign-cell { text-align: right; vertical-align: bottom; }
.sign-line-div { width: 150px; height: 1px; background: #555; margin: 0 0 4px auto; }
.sign-label { font-size: 8pt; color: #888; text-align: right; }
</style>
</head>
<body>

{{-- NAGŁÓWEK --}}
<table class="hdr-tbl">
<tr>
    <td style="width:70px; padding-right:12px; vertical-align:top;">
        @if($logoBase64)
        <img src="{{ $logoBase64 }}" width="60" alt="Logo {{ $companySettings?->name ?? 'firmy' }}">
        @endif
    </td>
    <td>
        <div class="brand-sub">{!! nl2br(e($companySettings?->offerTagline() ?? \App\Models\CompanySettings::DEFAULT_OFFER_TAGLINE)) !!}</div>
    </td>
    <td style="text-align:right; white-space:nowrap;">
        <div class="doc-ref-num">{{ isset($workOrder) ? 'ZLECENIE NR' : 'OFERTA NR' }} {{ $offer->fullNumber() }}</div>
        <div class="doc-ref-dates">
            Data wystawienia: <strong>{{ isset($workOrder) ? ($workOrder->issued_on?->format('d.m.Y') ?? '........................') : $offer->created_at->format('d.m.Y') }}</strong>
        </div>
    </td>
</tr>
</table>

<div class="header-spacing"></div>

{{-- TYTUŁ --}}
<div class="offer-title">
    <div class="offer-title-main">{{ $offer->offer_title ?? 'Oferta handlowa' }}</div>
    <div class="offer-title-sub">@isset($workOrder){{ $workOrder->is_template ? 'WZÓR ZLECENIA' : ($workOrder->status === 'draft' ? 'ROBOCZE – niewystawione' : 'Zlecenie realizacji prac') }}@else Oferta handlowa przygotowana przez {{ $companySettings?->name ?? 'firmę' }} @endisset</div>
</div>

{{-- WYSTAWCA / ODBIORCA --}}
<table style="width:100%; border-collapse:collapse; border-spacing:0; margin-bottom:22px;">
<tr>
    {{-- Wystawca --}}
    <td class="party-accent">&nbsp;</td>
    <td class="party-inner" style="width:48%;">
        <div class="party-lbl">{{ isset($workOrder) ? 'Zamawiający' : 'Wystawca oferty' }}</div>
        <div class="party-name">{{ $companySettings->name ?? config('app.name', 'Firma') }}</div>
        <div class="party-det">
            @if($companySettings?->address){{ $companySettings->address }}<br>@endif
            @if($companySettings?->postcode || $companySettings?->city)
                {{ trim(($companySettings->postcode ?? '').' '.($companySettings->city ?? '')) }}<br>
            @endif
            @if($companySettings?->nip)NIP: {{ $companySettings->nip }}<br>@endif
            @if($companySettings?->phone)tel. {{ $companySettings->phone }}<br>@endif
            @if($companySettings?->email){{ $companySettings->email }}<br>@endif
            @if($offer->assignedUser)
                Opiekun: {{ $offer->assignedUser->name }}
            @endif
        </div>
    </td>

    <td style="width:12px; padding:0;"></td>

    {{-- Odbiorca --}}
    <td class="party-accent">&nbsp;</td>
    <td class="party-inner" style="width:48%;">
        <div class="party-lbl">{{ isset($workOrder) ? 'Wykonawca' : 'Odbiorca oferty' }}</div>
        <div class="party-name">{{ $offer->company->name ?? '—' }}</div>
        <div class="party-det">
            @if($offer->company->address ?? false){{ $offer->company->address }}<br>@endif
            @if($offer->company->city ?? false){{ $offer->company->city }}<br>@endif
            @if($offer->company->nip ?? false)NIP: {{ $offer->company->nip }}<br>@endif
            @if($offer->company->email ?? false){{ $offer->company->email }}<br>@endif
            @if($offer->company->phone ?? false)tel. {{ $offer->company->phone }}@endif
        </div>
    </td>
</tr>
</table>

@isset($workOrder)
<div class="sec-content">
    <strong>Miejsce:</strong> {{ $workOrder->place ?: '........................' }}<br>
    <strong>Oferta wykonawcy:</strong> {{ $workOrder->offer_reference ?: '—' }} @if($workOrder->offer_date) / {{ $workOrder->offer_date->format('d.m.Y') }} @endif<br>
    <strong>Kontakt zamawiającego:</strong> {{ $workOrder->our_contact ?: '........................' }}<br>
    <strong>Kontakt wykonawcy:</strong> {{ $workOrder->supplier_contact ?: '........................' }}
</div>
@endisset
{{-- SEKCJE OPISOWE (przed wyceną) --}}
@php
    $__textSections = $offer->text_sections;
    if (empty($__textSections)) {
        $__textSections = [
            ['name' => 'Przedmiot oferty', 'content' => $offer->content_subject ?? ''],
            ['name' => 'Zakres prac', 'content' => $offer->content_scope ?? ''],
        ];
    }
    // Dla ofert sprzed tej zmiany zachowujemy dawny układ: dwie pierwsze
    // sekcje przed wyceną, kolejne po niej.
    $__firstTwoTextSections = [];
    $__restTextSections = [];
    foreach ($__textSections as $__index => $__section) {
        $__placement = $__section['placement'] ?? ($__index < 2 ? 'before_price' : 'after_price');
        if ($__placement === 'after_price') {
            $__restTextSections[] = $__section;
        } else {
            $__firstTwoTextSections[] = $__section;
        }
    }
    // mPDF potrafi utrzymać razem mały blok, ale nie całą wielostronicową
    // sekcję. Dlatego łączymy nagłówek wyłącznie z pierwszym akapitem.
    $__splitTextSection = function ($content) {
        $content = (string) $content;
        if (preg_match('/^\s*((?:<h[23][^>]*>.*?<\/h[23]>\s*)?<p\b[^>]*>.*?<\/p>)(.*)$/is', $content, $matches)) {
            return [$matches[1], $matches[2]];
        }

        return ['', $content];
    };
@endphp

@foreach($__firstTwoTextSections as $section)
    @php
        $photos = app(\App\Services\OfferContentService::class)->sectionPhotos($section);
    @endphp
    @continue(empty(trim(strip_tags($section['content'] ?? ''))) && !$photos)
    @php
        [$sectionIntro, $sectionRest] = $__splitTextSection($section['content'] ?? '');
    @endphp
    <div class="sec-block">
        <div class="sec-header-with-intro">
            <table class="sec-hdr-tbl"><tr>
                <td class="sec-lbl-text">{{ $section['name'] }}</td>
                <td class="sec-lbl-line"></td>
            </tr></table>
            @if($sectionIntro)<div class="sec-content">{!! $sectionIntro !!}</div>@endif
            @if(!$sectionIntro && !$sectionRest && $photos)
                @include('offers.partials.section-photos', ['photos' => [array_shift($photos)]])
            @endif
        </div>
        @if($sectionRest)<div class="sec-content">{!! $sectionRest !!}</div>@endif
        @include('offers.partials.section-photos', ['photos' => $photos])
    </div>
@endforeach

{{-- TABELA WYCENY (price_sections) --}}
@php
    $sectionsOnly = $sectionsOnly ?? false;
    $sections = $offer->price_sections ?? [];
    $multiSection = count($sections) > 1;
    $priceRowCount = 0;

    // Suma wszystkich z_narzutem ze wszystkich sekcji
    $netServices = 0;
    foreach ($sections as $sec) {
        foreach ($sec['rows'] ?? [] as $row) {
            $priceRowCount++;
            $netServices += (float)($row['z_narzutem'] ?? 0);
        }
    }
    // Krótka wycena wygląda źle, gdy nagłówek i pozycje zostają na jednej
    // stronie, a suma netto samotnie na następnej. Długie tabele nadal mogą
    // łamać się naturalnie między stronami.
    $delegationCount = $offer->show_unit_prices
        ? (count($offer->delegations ?? []) ?: ($offer->offerDelegation ? 1 : 0))
        : 0;
    $keepPricingTogether = $priceRowCount > 0 && ($priceRowCount + $delegationCount) <= 4;
@endphp

@if($keepPricingTogether)<div class="pricing-keep">@endif
@if(count($sections) > 0)
<div class="sec-block">
    <table class="sec-hdr-tbl"><tr>
        <td class="sec-lbl-text">Wycena</td>
        <td class="sec-lbl-line"></td>
    </tr></table>

    <table class="price-tbl">
        <thead>
        @if($sectionsOnly)
        <tr>
            <th>Sekcja</th>
            @if($offer->show_unit_prices && ($offer->show_total ?? true))
            <th class="r" style="width:24%">Wartość netto</th>
            @endif
        </tr>
        @else
        <tr>
            <th style="width:5%">#</th>
            <th>Opis</th>
            <th class="c" style="width:10%">Ilość</th>
            <th class="c" style="width:12%">Jedn.</th>
            @if($offer->show_unit_prices)
                <th class="r" style="width:18%">Kwota</th>
            @endif
        </tr>
        @endif
        </thead>
        <tbody>
        @foreach($sections as $section)
            @php
                $sectionTotal = collect($section['rows'] ?? [])
                    ->sum(fn ($row) => (float) ($row['z_narzutem'] ?? 0));
            @endphp
            @if($sectionsOnly)
            <tr class="section-summary-row">
                <td class="section-summary-name">{{ $section['name'] }}</td>
                @if($offer->show_unit_prices && ($offer->show_total ?? true))
                <td class="section-summary-value">{{ number_format($sectionTotal, 2, ',', ' ') }} zł</td>
                @endif
            </tr>
            @else
            @if($multiSection || $offer->show_unit_prices || !empty($section['photos']))
            <tr class="section-name-row">
                @if($offer->show_unit_prices && ($offer->show_total ?? true))
                    <td colspan="4">{{ $section['name'] }}</td>
                    <td class="section-name-total">{{ number_format($sectionTotal, 2, ',', ' ') }} zł</td>
                @else
                    <td colspan="{{ $offer->show_unit_prices ? 5 : 4 }}">{{ $section['name'] }}</td>
                @endif
            </tr>
            @endif
            @foreach($section['rows'] ?? [] as $i => $row)
            <tr>
                <td class="muted">{{ $i + 1 }}</td>
                <td>{{ $row['opis'] }}</td>
                <td class="c">{{ $row['ilosc'] }}</td>
                <td class="c">{{ $row['jedn'] }}</td>
                @if($offer->show_unit_prices)
                    <td class="r"><strong>{{ number_format((float)($row['z_narzutem'] ?? 0), 2, ',', ' ') }} zł</strong></td>
                @endif
            </tr>
            @endforeach
            @endif
            @php
                $photos = app(\App\Services\OfferContentService::class)->sectionPhotos($section);
            @endphp
            @foreach($photos as $photo)
            <tr><td style="text-align:center;" colspan="{{ $sectionsOnly ? (($offer->show_unit_prices && ($offer->show_total ?? true)) ? 2 : 1) : ($offer->show_unit_prices ? 5 : 4) }}">
                @include('offers.partials.section-photos', ['photos' => [$photo]])
            </td></tr>
            @endforeach
        @endforeach
        </tbody>
    </table>
</div>
@endif

{{-- DELEGACJE --}}
@php
    $delegSections = [];

    if (!empty($offer->delegations)) {
        // Nowy format — wiele lokalizacji jako JSON
        foreach ($offer->delegations as $loc) {
            $km      = (float)($loc['km'] ?? 0);
            $wyjazdy = (int)($loc['wyjazdy'] ?? 1);
            $osoby   = (int)($loc['osoby'] ?? 1);
            $noce    = (int)($loc['noce'] ?? 0);
            $sKm     = (float)($loc['stawka_km'] ?? 1.10);
            $sNoc    = (float)($loc['stawka_noc'] ?? 200);
            $total   = $km * 2 * $wyjazdy * $sKm + $noce * $osoby * $sNoc;
            if ($total > 0) {
                $delegSections[] = [
                    'nazwa' => $loc['nazwa'] ?? 'Siedziba zamawiającego',
                    'adres' => $loc['adres'] ?? '',
                    'total' => $total,
                ];
            }
        }
    } elseif ($offer->offerDelegation) {
        // Stary format — jeden rekord
        $del     = $offer->offerDelegation;
        $km      = (float)($del->km_do_klienta ?? 0);
        $wyjazdy = (int)($del->liczba_wyjazdow ?? 1);
        $osoby   = (int)($del->liczba_osob ?? 1);
        $noce    = (int)($del->liczba_noc ?? 0);
        $sKm     = (float)($del->stawka_km ?? 1.10);
        $sNoc    = (float)($del->stawka_noc ?? 200);
        $total   = $km * 2 * $wyjazdy * $sKm + $noce * $osoby * $sNoc;
        if ($total > 0) {
            $delegSections[] = [
                'nazwa' => 'Siedziba zamawiającego',
                'adres' => '',
                'total' => $total,
            ];
        }
    }

    $totalDel = collect($delegSections)->sum('total');
@endphp

@if($offer->show_unit_prices && count($delegSections) > 0)
<div class="sec-block">
    <table class="sec-hdr-tbl"><tr>
        <td class="sec-lbl-text">Delegacje</td>
        <td class="sec-lbl-line"></td>
    </tr></table>

    @foreach($delegSections as $loc)
    <div class="deleg-outer">
        <table class="deleg-row-tbl">
            <tr>
                <td>
                    <strong>{{ $loc['nazwa'] }}</strong>
                    @if($loc['adres'])
                        <br><span style="font-size:8pt;color:#888;">{{ $loc['adres'] }}</span>
                    @endif
                </td>
                @if($offer->show_unit_prices)
                <td class="r">{{ number_format($loc['total'], 2, ',', ' ') }} zł</td>
                @endif
            </tr>
        </table>
    </div>
    @endforeach
</div>
@endif

{{-- PODSUMOWANIE --}}
@php
    $totalNet = $netServices + ($totalDel ?? 0);
@endphp
@if($offer->show_total ?? true)
<table class="sum-tbl">
    @if($offer->show_unit_prices)
    <tr>
        <td class="muted">Suma usług netto</td>
        <td class="r">{{ number_format($netServices, 2, ',', ' ') }} zł</td>
    </tr>
    @if(($totalDel ?? 0) > 0)
    <tr>
        <td class="muted">Delegacje netto</td>
        <td class="r">{{ number_format($totalDel, 2, ',', ' ') }} zł</td>
    </tr>
    @endif
    @endif
    <tr class="sum-total">
        <td>Łącznie netto</td>
        <td class="r">{{ number_format($totalNet, 2, ',', ' ') }} zł</td>
    </tr>
</table>
@endif
@if($keepPricingTogether)</div>@endif

{{-- SEKCJE OPISOWE (po wycenie) --}}
@foreach($__restTextSections as $section)
    @php
        $photos = app(\App\Services\OfferContentService::class)->sectionPhotos($section);
    @endphp
    @continue(empty(trim(strip_tags($section['content'] ?? ''))) && !$photos)
    @php
        [$sectionIntro, $sectionRest] = $__splitTextSection($section['content'] ?? '');
    @endphp
    <div class="sec-block">
        <div class="sec-header-with-intro">
            <table class="sec-hdr-tbl"><tr>
                <td class="sec-lbl-text">{{ $section['name'] }}</td>
                <td class="sec-lbl-line"></td>
            </tr></table>
            @if($sectionIntro)<div class="sec-content">{!! $sectionIntro !!}</div>@endif
            @if(!$sectionIntro && !$sectionRest && $photos)
                @include('offers.partials.section-photos', ['photos' => [array_shift($photos)]])
            @endif
        </div>
        @if($sectionRest)<div class="sec-content">{!! $sectionRest !!}</div>@endif
        @include('offers.partials.section-photos', ['photos' => $photos])
    </div>
@endforeach

{{-- OPIS DODATKOWY --}}
@if(!empty($offer->additional_description))
<div class="sec-block">
    <table class="sec-hdr-tbl"><tr>
        <td class="sec-lbl-text">Opis dodatkowy</td>
        <td class="sec-lbl-line"></td>
    </tr></table>
    <div class="sec-content">{!! nl2br(e($offer->additional_description)) !!}</div>
</div>
@endif

@if(empty($offer->text_sections))
    {{-- fallback dla starych ofert bez text_sections --}}
    @if(!empty($offer->content_deadline))
    <div class="sec-block">
        <table class="sec-hdr-tbl"><tr><td class="sec-lbl-text">Termin realizacji</td><td class="sec-lbl-line"></td></tr></table>
        <div class="sec-content">{!! $offer->content_deadline !!}</div>
    </div>
    @endif
    @if(!empty($offer->content_payment))
    <div class="sec-block">
        <table class="sec-hdr-tbl"><tr><td class="sec-lbl-text">Warunki płatności</td><td class="sec-lbl-line"></td></tr></table>
        <div class="sec-content">{!! $offer->content_payment !!}</div>
    </div>
    @endif
@endif

@isset($workOrder)
<div class="sec-content" style="margin:14px 0">
VAT {{ $workOrder->vat_rate }}%: {{ number_format($workOrder->vat_cents/100,2,',',' ') }} zł ·
<strong>Brutto: {{ number_format(($workOrder->net_cents+$workOrder->vat_cents)/100,2,',',' ') }} zł</strong><br>
Zaliczka: {{ number_format($workOrder->advance_cents/100,2,',',' ') }} zł ·
Pozostało: {{ number_format(($workOrder->net_cents+$workOrder->vat_cents-$workOrder->advance_cents)/100,2,',',' ') }} zł
</div>
@if($workOrder->attachment_snapshot)
<div class="sec-content"><strong>Załączniki:</strong><ul>@foreach($workOrder->attachment_snapshot as $attachment)<li>{{$attachment['name']}}</li>@endforeach</ul></div>
@endif
<table class="footer-tbl"><tr>
<td class="sign-cell" style="width:50%;height:70px"><div class="sign-line-div"></div>{{ $workOrder->our_contact }}<br>ZAMAWIAJĄCY – podpis i data</td>
<td class="sign-cell" style="width:50%;height:70px"><div class="sign-line-div"></div>{{ $workOrder->supplier_contact }}<br>WYKONAWCA – potwierdzenie przyjęcia, podpis i data</td>
</tr></table>
@endisset
{{-- UWAGI --}}
@if($offer->notes)
<div class="sec-block">
    <table class="sec-hdr-tbl"><tr>
        <td class="sec-lbl-text">Uwagi</td>
        <td class="sec-lbl-line"></td>
    </tr></table>
    <div class="sec-content">{!! nl2br(e($offer->notes)) !!}</div>
</div>
@endif

{{-- FOOTER --}}
@unless(isset($workOrder))
<div class="footer-spacing"></div>
<table class="footer-tbl">
<tr>
    <td class="footer-info">
        {{ $companySettings->name ?? config('app.name', 'Firma') }}
        @if($companySettings?->address) · {{ $companySettings->address }}@endif
        @if($companySettings?->postcode || $companySettings?->city)
            , {{ trim(($companySettings->postcode ?? '').' '.($companySettings->city ?? '')) }}
        @endif
        <br>
        @if($companySettings?->nip)NIP: {{ $companySettings->nip }} · @endif
        @if($companySettings?->email){{ $companySettings->email }}@endif
        <br>
        {{ $offer->validityStatement() }} Wszystkie ceny podano w kwotach netto.
    </td>
    <td class="sign-cell">
        <table style="width:100%;border:0;border-collapse:collapse;">
            <tr><td class="sign-label" style="padding:0;text-align:right;">
                {{ $signature['name'] ?? $offer->signatureUser?->name ?? $offer->assignedUser?->name ?? 'Przedstawiciel firmy' }}
                @if($jobTitle = app(\App\Services\OfferContentService::class)->jobTitleFor($offer))<br>{{ $jobTitle }}@endif
            </td></tr>
            <tr><td style="padding:4px 0;text-align:right;">
                @if(!empty($signature))
                    <img src="{{ $signature['source'] }}" width="{{ $signature['width'] }}" height="{{ $signature['height'] }}" alt="Podpis">
                @else
                    <div class="sign-line-div"></div>
                @endif
            </td></tr>
            <tr><td class="sign-label" style="padding:0;text-align:right;">Podpis i pieczęć</td></tr>
        </table>
    </td>
</tr>
</table>
@endunless
</body>
</html>
