<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Zainstaluj aplikację — {{ $appBrand?->name ?? config('app.name') }}</title>
    @include('partials.pwa-head')
    <style>
        :root{--green:{{ $appBrand?->primaryColor() ?? '#1A4D3A' }}}
        *{box-sizing:border-box}body{margin:0;background:#f4f1ea;color:#20342f;font:16px/1.6 system-ui,sans-serif}.install-card{width:min(540px,calc(100% - 32px));margin:40px auto;background:#fff;border:1px solid #e5e1d8;border-radius:14px;padding:28px}.install-card img{width:80px;height:80px;border-radius:16px}.install-card h1{font-size:23px;margin:12px 0}.install-card h2{font-size:17px;margin-top:24px}.install-card p{color:#65716a}.install-card ol{padding-left:22px}.install-card li{margin:8px 0}.install-card a{color:var(--green)}.install-button{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:10px 18px;border:0;border-radius:8px;background:var(--green);color:white;font:600 16px system-ui;cursor:pointer}.install-button[hidden]{display:none}
        .install-card .install-button{color:#fff;text-decoration:none}
    </style>
</head>
<body>
<main class="install-card">
    <img src="{{ route('pwa.icon', ['size' => 192, 'v' => $appBrand?->updated_at?->timestamp ?? 1]) }}" alt="">
    <h1>{{ $appBrand?->name ?? config('app.name') }} na telefonie</h1>
    <p>Dodaj aplikację do ekranu początkowego. Uruchomisz ją z własnej ikony, w osobnym oknie.</p>
    <a href="#install-instructions" class="install-button" data-pwa-install>Zainstaluj aplikację</a>
    <p data-pwa-install-status role="status" aria-live="polite"></p>
    <section id="install-instructions" data-pwa-install-instructions tabindex="-1">
        <p>Jeśli nie pojawiło się okno instalacji, skorzystaj z instrukcji poniżej. Link otwarty w komunikatorze lub poczcie otwórz najpierw w Chrome albo Safari.</p>
        <h2>Android</h2>
        <ol><li>Otwórz tę stronę w Chrome.</li><li>Naciśnij „Zainstaluj aplikację” powyżej albo wybierz z menu przeglądarki „Dodaj do ekranu głównego” → „Zainstaluj”.</li></ol>
        <h2>iPhone / iPad</h2>
        <ol><li>Otwórz tę stronę w Safari.</li><li>Wybierz „Udostępnij” → „Do ekranu początkowego”. Jeśli pojawi się opcja „Otwórz jako aplikację internetową”, pozostaw ją włączoną, a następnie naciśnij „Dodaj”.</li></ol>
        <p>Do pracy z danymi potrzebujesz połączenia z internetem. Aktualizacje aplikacji otrzymujesz automatycznie.</p>
    </section>
    <a href="{{ route('pwa.open') }}">Przejdź do programu →</a>
</main>
</body>
</html>
