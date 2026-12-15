<aside class="pwa-install-banner" data-pwa-banner aria-label="Instalacja aplikacji na telefonie" hidden style="--pwa-brand:{{ $appBrand?->primaryColor() ?? '#1A4D3A' }}">
    <img src="{{ route('pwa.icon', ['size' => 192, 'v' => $appBrand?->updated_at?->timestamp ?? 1], false) }}" width="44" height="44" alt="">
    <div class="pwa-banner-copy"><strong>Zainstaluj aplikację na telefonie</strong><span>Dodaj ikonę {{ $appBrand?->short_name ?: $appBrand?->name ?: config('app.name') }} do ekranu głównego.</span></div>
    <button type="button" class="pwa-banner-close" data-pwa-dismiss aria-label="Zamknij informację o instalacji">×</button>
    <a class="pwa-banner-action" href="{{ route('pwa.install', [], false) }}" data-pwa-install>Zainstaluj aplikację</a>
</aside>
