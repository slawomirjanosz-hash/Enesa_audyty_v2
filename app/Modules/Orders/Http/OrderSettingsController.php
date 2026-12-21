<?php

namespace App\Modules\Orders\Http;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Orders\Jobs\SyncOrderMailbox;
use App\Modules\Orders\Models\OrderAiSetting;
use App\Modules\Orders\Models\OrderMailbox;
use App\Modules\Orders\Services\MailProvider;
use App\Modules\Orders\Services\OrderAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class OrderSettingsController extends Controller
{
    private function check(Request $r): void
    {
        abort_unless(app(OrderAccess::class)->allowed($r->user(), 'orders.settings'), 403);
    }

    public function index(Request $r)
    {
        $this->check($r);

        return view('orders.settings', ['mailboxes' => OrderMailbox::with('senderRules.company', 'senderRules.owner')->get(), 'ai' => OrderAiSetting::current(),
            'companies' => Company::where('company_type', 'client')->where('is_owner', false)->whereNull('archived_at')->orderBy('name')->get(), 'workers' => app(OrderAccess::class)->workers()]);
    }

    public function ai(Request $r)
    {
        $this->check($r);
        $data = $r->validate(['provider' => 'required|in:anthropic,openai', 'model' => 'nullable|string|max:120', 'api_key' => 'nullable|string|max:500', 'enabled' => 'nullable|boolean', 'remove_key' => 'nullable|boolean']);
        $setting = OrderAiSetting::current();
        if ($r->boolean('remove_key')) {
            $setting->api_key = null;
        } elseif ($r->filled('api_key')) {
            $setting->api_key = $data['api_key'];
        }
        $setting->provider = $data['provider'];
        $setting->model = $data['model'] ?? null;
        $setting->enabled = $r->boolean('enabled');
        if ($setting->enabled && (! $setting->api_key || ! $setting->model)) {
            throw ValidationException::withMessages(['model' => 'Włączenie analizy wymaga modelu i klucza API.']);
        }
        $setting->save();

        return back()->with('success', 'Zapisano ustawienia AI.');
    }

    public function mailbox(Request $r)
    {
        $this->check($r);
        $data = $r->validate(['email' => 'required|email|max:255', 'imap_host' => 'required|string|max:255', 'imap_port' => 'required|integer|min:1|max:65535',
            'smtp_host' => 'required|string|max:255', 'smtp_port' => 'required|integer|min:1|max:65535', 'imap_encryption' => 'required|in:ssl,tls',
            'smtp_encryption' => 'required|in:ssl,tls', 'username' => 'nullable|string|max:500', 'password' => 'nullable|string|max:2000', 'enabled' => 'nullable|boolean']);
        $box = OrderMailbox::firstOrNew(['email' => mb_strtolower($data['email'])]);
        foreach (['username', 'password'] as $field) {
            if (! $r->filled($field)) {
                unset($data[$field]);
            }
        }
        unset($data['email']);
        $box->fill($data);
        $box->enabled = $r->boolean('enabled');
        $box->sender_filter_enabled = true;
        if (! $box->username || ! $box->password) {
            throw ValidationException::withMessages(['email' => 'Podaj dane uwierzytelniające skrzynki.']);
        }
        $box->save();

        return back()->with('success', 'Zapisano skrzynkę. Odbierana będzie wyłącznie poczta od nadawców z aktywnych reguł.');
    }

    public function rule(Request $r, OrderMailbox $mailbox)
    {
        $this->check($r);
        $data = $r->validate(['sender_email' => 'required|email|max:255', 'company_id' => 'required|integer', 'owner_id' => 'required|integer', 'hourly_rate' => ['nullable', 'regex:/^\d{1,7}([.,]\d{1,2})?$/D'], 'enabled' => 'nullable|boolean']);
        abort_unless(Company::where('company_type', 'client')->where('is_owner', false)->whereNull('archived_at')->whereKey($data['company_id'])->exists(), 422);
        abort_unless(app(OrderAccess::class)->workers()->contains('id', (int) $data['owner_id']), 422);
        $data['sender_email'] = mb_strtolower($data['sender_email']);
        $data['hourly_rate_cents'] = OrderController::cents($data['hourly_rate'] ?? null) ?? 0;
        unset($data['hourly_rate']);
        $data['enabled'] = $r->boolean('enabled');
        $mailbox->senderRules()->updateOrCreate(['sender_email' => $data['sender_email']], $data);

        return back()->with('success', 'Zapisano regułę nadawcy.');
    }

    public function test(Request $r, OrderMailbox $mailbox, string $kind)
    {
        $this->check($r);
        try {
            $provider = app(MailProvider::class);
            $kind === 'imap' ? $provider->testIncoming($mailbox) : $provider->testOutgoing($mailbox);
            $result = 'Połączenie poprawne — '.now()->format('d.m.Y H:i');
        } catch (\Throwable $e) {
            $result = 'Nie udało się połączyć. Sprawdź konfigurację i włączenie połączeń pocztowych.';
        }
        $mailbox->update([$kind.'_test_status' => $result]);

        return back()->with('success', 'Zapisano wynik testu '.strtoupper($kind).'.');
    }

    public function sync(Request $r, OrderMailbox $mailbox)
    {
        $this->check($r);
        abort_unless($mailbox->enabled, 422, 'Najpierw włącz skrzynkę.');
        SyncOrderMailbox::dispatch($mailbox->id);

        return back()->with('success', 'Zlecono pobranie poczty.');
    }
}
