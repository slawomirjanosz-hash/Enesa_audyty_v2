<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanySettings;
use App\Support\OfferDesign;
use App\Support\WebAddress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class CompanySettingsController extends Controller
{
    public function index()
    {
        $company = CompanySettings::first();

        return view('settings.company.index', compact('company'));
    }

    public function update(Request $request)
    {
        $request->merge(['nip' => Company::normalizeNip($request->nip)]);
        if ($request->has('website')) {
            $request->merge(['website' => WebAddress::normalize($request->input('website'))]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'short_name' => ['nullable', 'string', 'max:20'],
            'app_display_name' => ['nullable', 'string', 'max:255'],
            'tagline' => ['nullable', 'string', 'max:255'],
            'offer_tagline' => ['nullable', 'string', 'max:500'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'postcode' => ['nullable', 'string', 'max:10'],
            'nip' => ['nullable', 'digits:10'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'primary_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'offer_design_style' => ['sometimes', 'string', Rule::in(array_keys(OfferDesign::STYLES))],
            'welcome_page_mode' => ['required', 'in:audit,general,login_only'],
            'enabled_modules' => ['nullable', 'array'],
            'enabled_modules.*' => ['string', Rule::in(array_keys(CompanySettings::APP_MODULES))],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'logo_background_enabled' => ['nullable', 'boolean'],
            'logo_background_color' => ['nullable', 'required_if:logo_background_enabled,1', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        $logo = $request->file('logo');
        unset($data['logo']);
        if (array_key_exists('logo_background_enabled', $data) && ! $request->boolean('logo_background_enabled')) {
            $data['logo_background_color'] = null;
        }
        unset($data['logo_background_enabled']);
        $data['short_name'] = CompanySettings::normalizeShortName($data['short_name'] ?? null, $data['name']);
        $data['enabled_modules'] = array_values($data['enabled_modules'] ?? []);

        // Update the same settings record used by navigation and module middleware.
        $settings = CompanySettings::firstOrNew();
        $settings->fill($data)->save();

        if ($logo) {
            if ($settings->logo_path) {
                Storage::disk('public')->delete($settings->logo_path);
            }

            $settings->update([
                'logo_path' => $logo->store('branding', 'public'),
                'logo_data' => base64_encode($logo->getContent()),
                'logo_mime' => $logo->getMimeType(),
            ]);
        }

        // Keep the owner Company record in sync
        $this->syncOwnerCompany();

        $request->attributes->remove('app_brand');
        $request->attributes->remove('app_brand_loaded');

        return redirect()->route('settings.company')
            ->with('success', 'Dane firmy zostały zapisane.');
    }

    public function syncOwner()
    {
        $this->syncOwnerCompany();

        return redirect()->route('settings.company')
            ->with('success', 'Firma właściciela została zsynchronizowana z bazą danych.');
    }

    private function syncOwnerCompany(): void
    {
        $settings = CompanySettings::first();
        if (! $settings) {
            return;
        }

        Company::updateOrCreate(
            ['is_owner' => true],
            [
                'name' => $settings->name,
                'nip' => $settings->nip,
                'email' => $settings->email,
                'phone' => $settings->phone,
                'address' => $settings->address,
                'postcode' => $settings->postcode,
                'city' => $settings->city,
                'is_owner' => true,
            ]
        );
    }
}
