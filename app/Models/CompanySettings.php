<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CompanySettings extends Model
{
    public const DEFAULT_OFFER_TAGLINE = "Efektywność Energetyczna\nBiałe Certyfikaty · ISO 50001";

    public const APP_MODULES = [
        'dashboard' => 'Dashboard',
        'orders' => 'Asystent kancelarii',
        'calendar' => 'Kalendarz',
        'hr' => 'HR',
        'crm' => 'CRM i firmy',
        'offers' => 'Oferty i zapytania',
        'projects' => 'Projekty',
        'financial_plans' => 'Plan finansowy działu',
        'audits' => 'Audyty',
        'documents' => 'Dokumenty',
        'client_zone' => 'Strefa klienta',
        'cylinders' => 'Przeglądy urządzeń',
        'warehouse' => 'Magazyn',
        'expenses' => 'Rozliczenia faktur',
    ];

    public static function defaultModules(): array
    {
        return array_values(array_diff(array_keys(self::APP_MODULES), ['cylinders', 'warehouse', 'expenses', 'orders']));
    }

    protected $fillable = [
        'name',
        'short_name',
        'app_display_name',
        'tagline',
        'offer_tagline',
        'email',
        'phone',
        'address',
        'city',
        'postcode',
        'nip',
        'website',
        'logo_path',
        'logo_data',
        'logo_mime',
        'logo_background_color',
        'primary_color',
        'offer_design_style',
        'welcome_page_mode',
        'enabled_modules',
        'hr_km_rate',
        'hr_diet_rate',
        'hr_vehicle_manager_ids',
    ];

    protected $casts = [
        'enabled_modules' => 'array',
        'hr_km_rate' => 'decimal:4',
        'hr_diet_rate' => 'decimal:2',
        'hr_vehicle_manager_ids' => 'array',
    ];

    public function moduleEnabled(string $module): bool
    {
        return in_array($module, $this->enabled_modules ?? self::defaultModules(), true);
    }

    public static function normalizeShortName(?string $shortName, ?string $companyName = null): string
    {
        $normalized = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', Str::ascii((string) $shortName)));

        if ($normalized !== '') {
            return Str::limit($normalized, 20, '');
        }

        $companyName = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', Str::ascii((string) $companyName)));

        return Str::substr($companyName, 0, 2) ?: 'FI';
    }

    public function offerShortName(): string
    {
        return self::normalizeShortName($this->short_name, $this->name);
    }

    public function applicationDisplayName(): string
    {
        return trim((string) $this->app_display_name)
            ?: (trim((string) $this->short_name) ?: ($this->name ?: 'ENESA'));
    }

    public function offerTagline(): string
    {
        return trim((string) $this->offer_tagline) ?: self::DEFAULT_OFFER_TAGLINE;
    }

    public static function moduleIsEnabled(string $module): bool
    {
        return static::query()->first()?->moduleEnabled($module) ?? in_array($module, self::defaultModules(), true);
    }

    public static function staffLandingRoute(): string
    {
        $routes = [
            'dashboard' => 'dashboard',
            'orders' => 'orders.home',
            'calendar' => 'calendar.index',
            'crm' => 'crm.index',
            'offers' => 'offers.index',
            'projects' => 'projects.index',
            'audits' => 'audit-types.index',
            'cylinders' => 'cylinders.index',
            'warehouse' => 'warehouse.index',
            'documents' => 'documents.index',
            'client_zone' => 'client-zone.index',
        ];

        foreach ($routes as $module => $route) {
            if (static::moduleIsEnabled($module)) {
                return $route;
            }
        }

        return 'profile.edit';
    }

    public function logoBackgroundColor(): ?string
    {
        return preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $this->logo_background_color)
            ? strtoupper($this->logo_background_color)
            : null;
    }

    public function brandingVersion(): string
    {
        return ($this->updated_at?->timestamp ?? 1).'-'.ltrim($this->logoBackgroundColor() ?? 'default', '#');
    }

    public function primaryColor(): string
    {
        return preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $this->primary_color)
            ? strtoupper($this->primary_color)
            : '#1A4D3A';
    }

    /** Equivalent of 50% brand-color opacity over white, supported by PDF and Word. */
    public function documentHeaderColor(): string
    {
        $rgb = str_split(substr($this->primaryColor(), 1), 2);

        return '#'.implode('', array_map(
            fn (string $channel): string => sprintf('%02X', (int) round((hexdec($channel) + 255) / 2)),
            $rgb
        ));
    }

    public function logoUrl(): string
    {
        if ($this->logo_data) {
            return route('branding.logo', ['v' => $this->updated_at?->timestamp], false);
        }

        if ($this->logo_path && Storage::disk('public')->exists($this->logo_path)) {
            return Storage::disk('public')->url($this->logo_path);
        }

        return asset('Logo2.png');
    }

    public function logoDataUri(): ?string
    {
        if ($this->logo_data) {
            return 'data:'.($this->logo_mime ?: 'image/png').';base64,'.$this->logo_data;
        }

        if ($this->logo_path && Storage::disk('public')->exists($this->logo_path)) {
            $disk = Storage::disk('public');

            return 'data:'.($disk->mimeType($this->logo_path) ?: 'image/png')
                .';base64,'.base64_encode($disk->get($this->logo_path));
        }

        $defaultLogo = public_path('Logo2.png');

        if (! is_file($defaultLogo)) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode(file_get_contents($defaultLogo));
    }
}
