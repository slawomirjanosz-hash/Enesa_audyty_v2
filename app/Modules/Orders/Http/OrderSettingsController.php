<?php

namespace App\Modules\Orders\Http;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Orders\Models\OrderAiSetting;
use App\Modules\Orders\Models\OrderMailbox;
use App\Modules\Orders\Models\OrderSenderRule;
use App\Modules\Orders\Services\MailProvider;
use App\Modules\Orders\Services\OrderAccess;
use App\Modules\Orders\Services\OrderMailSync;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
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
        $r->validate(['section' => 'nullable|in:mailboxes,analysis', 'mailbox' => 'nullable|integer']);
        $mailboxes = OrderMailbox::with(['senderRules' => fn ($q) => $q->orderBy('sender_email'), 'senderRules.company', 'senderRules.owner'])->orderBy('email')->get();
        $selectedMailbox = $r->filled('mailbox') ? $mailboxes->firstWhere('id', (int) $r->mailbox) : $mailboxes->first();
        abort_if($r->filled('mailbox') && ! $selectedMailbox, 404);

        return view('orders.settings', ['mailboxes' => $mailboxes, 'selectedMailbox' => $selectedMailbox,
            'section' => $r->input('section', 'mailboxes'), 'ai' => OrderAiSetting::configured()]);
    }

    public function ai(Request $r)
    {
        $this->check($r);
        $r->validate(['enabled' => 'nullable|boolean']);
        $setting = OrderAiSetting::current();
        $setting->enabled = $r->boolean('enabled');
        if ($setting->enabled && ! OrderAiSetting::configured()->ready()) {
            throw ValidationException::withMessages(['enabled' => 'Analiza AI wymaga konfiguracji na serwerze. Skontaktuj się z administratorem.']);
        }
        $setting->save();

        return redirect()->route('orders.settings', ['section' => 'analysis'])->with('success', 'Zapisano ustawienia analizy wiadomości.');
    }

    public function mailboxCreate(Request $r)
    {
        $this->check($r);

        return view('orders.settings-mailbox', ['mailbox' => new OrderMailbox(['imap_port' => 993, 'smtp_port' => 587, 'imap_encryption' => 'ssl', 'smtp_encryption' => 'tls', 'enabled' => false])]);
    }

    public function mailboxEdit(Request $r, OrderMailbox $mailbox)
    {
        $this->check($r);

        return view('orders.settings-mailbox', compact('mailbox'));
    }

    public function mailbox(Request $r)
    {
        return $this->saveMailbox($r, new OrderMailbox);
    }

    public function mailboxUpdate(Request $r, OrderMailbox $mailbox)
    {
        return $this->saveMailbox($r, $mailbox);
    }

    private function saveMailbox(Request $r, OrderMailbox $mailbox)
    {
        $this->check($r);
        $r->merge(['email' => mb_strtolower(trim((string) $r->email))]);
        $data = $r->validate([
            'email' => ['required', 'email', 'max:255', Rule::unique('legal_mailboxes', 'email')->whereNull('deleted_at')->ignore($mailbox->id)],
            'imap_host' => 'required|string|max:255', 'imap_port' => 'required|integer|min:1|max:65535',
            'smtp_host' => 'required|string|max:255', 'smtp_port' => 'required|integer|min:1|max:65535',
            'imap_encryption' => 'required|in:ssl,tls', 'smtp_encryption' => 'required|in:ssl,tls',
            'username' => ($mailbox->exists ? 'nullable' : 'required').'|string|max:500',
            'password' => ($mailbox->exists ? 'nullable' : 'required').'|string|max:2000',
            'enabled' => 'nullable|boolean', 'after_save' => 'nullable|in:test_imap',
        ], ['email.unique' => 'Ta skrzynka jest już podłączona. Wybierz przy niej „Edytuj połączenie”.']);
        foreach (['username', 'password'] as $field) {
            if (! $r->filled($field)) {
                unset($data[$field]);
            }
        }
        if (! $mailbox->exists) {
            $mailbox = OrderMailbox::onlyTrashed()->where('email', $data['email'])->first() ?? $mailbox;
        }
        unset($data['after_save']);
        $mailbox->fill($data);
        $mailbox->enabled = $r->boolean('enabled') && (bool) $mailbox->import_from;
        $mailbox->sender_filter_enabled = true;
        if ($mailbox->isDirty(['email', 'imap_host', 'imap_port', 'imap_encryption', 'username', 'password'])) {
            $mailbox->imap_test_status = null;
        }
        if ($mailbox->isDirty(['email', 'smtp_host', 'smtp_port', 'smtp_encryption', 'username', 'password'])) {
            $mailbox->smtp_test_status = null;
        }
        $mailbox->deleted_at = null;
        $mailbox->save();
        if ($r->input('after_save') === 'test_imap' && config('orders.real_mail')) {
            $ok = $this->testConnection($mailbox, 'imap');

            return $this->backToMailbox($mailbox)->with($ok ? 'success' : 'error', $ok ? 'Zapisano skrzynkę. Test odbioru zakończył się poprawnie.' : 'Zapisano skrzynkę, ale test odbioru nie powiódł się. Szczegóły znajdziesz poniżej.');
        }

        return $this->backToMailbox($mailbox)->with('success', 'Zapisano skrzynkę. Każdego obsługiwanego klienta dodaj jako osobną regułę tej skrzynki.');
    }

    public function mailboxDestroy(Request $r, OrderMailbox $mailbox)
    {
        $this->check($r);
        $r->validate(['confirm_delete' => 'required|accepted']);
        DB::transaction(function () use ($mailbox) {
            $box = OrderMailbox::whereKey($mailbox->id)->lockForUpdate()->firstOrFail();
            $box->update(['enabled' => false, 'username' => '', 'password' => '', 'imap_test_status' => null, 'smtp_test_status' => null, 'sync_status' => null]);
            $box->senderRules()->delete();
            $box->delete();
        });

        return redirect()->route('orders.settings')->with('success', 'Usunięto połączenie skrzynki i jej reguły. Pobrane wiadomości, zlecenia, dokumenty i historia pozostały zachowane.');
    }

    public function mailboxStatus(Request $r, OrderMailbox $mailbox)
    {
        $this->check($r);
        $r->validate(['enabled' => 'required|boolean']);
        if ($r->boolean('enabled') && ! $mailbox->import_from) {
            throw ValidationException::withMessages(['import_from' => 'Najpierw ustaw zakres dat pobierania.']);
        }
        $mailbox->update(['enabled' => $r->boolean('enabled'), 'sender_filter_enabled' => true]);

        return $this->backToMailbox($mailbox)->with('success', $mailbox->enabled ? 'Włączono odbiór z tej skrzynki. Obejmuje wyłącznie nadawców z aktywnych reguł.' : 'Wstrzymano odbiór z tej skrzynki. Zapisane wiadomości i reguły pozostają dostępne.');
    }

    private function ruleChoices(): array
    {
        return ['companies' => Company::where('company_type', 'client')->where('is_owner', false)->whereNull('archived_at')->orderBy('name')->get(),
            'workers' => app(OrderAccess::class)->workers()];
    }

    public function ruleCreate(Request $r, OrderMailbox $mailbox)
    {
        $this->check($r);

        return view('orders.settings-rule', ['mailbox' => $mailbox, 'rule' => new OrderSenderRule(['enabled' => true, 'hourly_rate_cents' => 0])] + $this->ruleChoices());
    }

    public function ruleEdit(Request $r, OrderMailbox $mailbox, OrderSenderRule $rule)
    {
        $this->check($r);
        $this->checkRule($mailbox, $rule);

        return view('orders.settings-rule', compact('mailbox', 'rule') + $this->ruleChoices());
    }

    public function rule(Request $r, OrderMailbox $mailbox)
    {
        return $this->saveRule($r, $mailbox, new OrderSenderRule);
    }

    public function ruleUpdate(Request $r, OrderMailbox $mailbox, OrderSenderRule $rule)
    {
        $this->check($r);
        $this->checkRule($mailbox, $rule);

        return $this->saveRule($r, $mailbox, $rule);
    }

    private function saveRule(Request $r, OrderMailbox $mailbox, OrderSenderRule $rule)
    {
        $this->check($r);
        $r->merge(['sender_email' => mb_strtolower(trim((string) $r->sender_email))]);
        $data = $r->validate([
            'sender_email' => ['required', 'email', 'max:255', Rule::unique('legal_sender_rules', 'sender_email')->where('mailbox_id', $mailbox->id)->ignore($rule->id)],
            'company_id' => 'required|integer', 'owner_id' => 'required|integer',
            'hourly_rate' => ['nullable', 'regex:/^\d{1,7}([.,]\d{1,2})?$/D'], 'enabled' => 'nullable|boolean',
        ], ['sender_email.unique' => 'Ten nadawca ma już regułę w tej skrzynce. Edytuj istniejącą regułę.']);
        if (! Company::where('company_type', 'client')->where('is_owner', false)->whereNull('archived_at')->whereKey($data['company_id'])->exists()) {
            throw ValidationException::withMessages(['company_id' => 'Wybierz aktywnego klienta.']);
        }
        if (! app(OrderAccess::class)->workers()->contains('id', (int) $data['owner_id'])) {
            throw ValidationException::withMessages(['owner_id' => 'Wybierz osobę z dostępem do zleceń.']);
        }
        $data['hourly_rate_cents'] = OrderController::cents($data['hourly_rate'] ?? null) ?? 0;
        unset($data['hourly_rate']);
        $data['enabled'] = $r->boolean('enabled');
        $rule->fill($data);
        $rule->mailbox_id = $mailbox->id;
        $rule->save();

        return $this->backToMailbox($mailbox)->with('success', 'Zapisano regułę klienta dla skrzynki '.$mailbox->email.'. Dotyczy nowych wiadomości; nie zmienia wcześniejszych zleceń.');
    }

    public function ruleStatus(Request $r, OrderMailbox $mailbox, OrderSenderRule $rule)
    {
        $this->check($r);
        $this->checkRule($mailbox, $rule);
        $r->validate(['enabled' => 'required|boolean']);
        $rule->update(['enabled' => $r->boolean('enabled')]);

        return $this->backToMailbox($mailbox)->with('success', $rule->enabled ? 'Włączono regułę nadawcy.' : 'Wstrzymano regułę. Nowe wiadomości od tego nadawcy nie będą pobierane.');
    }

    private function checkRule(OrderMailbox $mailbox, OrderSenderRule $rule): void
    {
        abort_unless((int) $rule->mailbox_id === (int) $mailbox->id, 404);
    }

    private function backToMailbox(OrderMailbox $mailbox)
    {
        return redirect()->route('orders.settings', ['mailbox' => $mailbox->id]);
    }

    public function test(Request $r, OrderMailbox $mailbox, string $kind)
    {
        $this->check($r);
        if (! config('orders.real_mail')) {
            return $this->backToMailbox($mailbox)->with('error', 'Połączenia z pocztą są wyłączone w konfiguracji instalacji. Test nie został wykonany.');
        }
        $ok = $this->testConnection($mailbox, $kind);

        return $this->backToMailbox($mailbox)->with($ok ? 'success' : 'error', $ok ? 'Połączenie '.strtoupper($kind).' działa poprawnie.' : 'Test '.strtoupper($kind).' nie powiódł się. Sprawdź wynik i wybierz „Edytuj połączenie”.');
    }

    private function testConnection(OrderMailbox $mailbox, string $kind): bool
    {
        try {
            $provider = app(MailProvider::class);
            $kind === 'imap' ? $provider->testIncoming($mailbox) : $provider->testOutgoing($mailbox);
            $result = 'Połączenie poprawne — '.now()->format('d.m.Y H:i');
            $ok = true;
        } catch (\Throwable $e) {
            $result = $this->connectionError($e);
            $ok = false;
        }
        $mailbox->update([$kind.'_test_status' => $result]);

        return $ok;
    }

    private function connectionError(\Throwable $error): string
    {
        do {
            $description = strtolower(get_class($error).' '.$error->getMessage());
            if (str_contains($description, 'application-specific password') || str_contains($description, 'app password')) {
                return 'Gmail wymaga hasła aplikacji. Wybierz „Edytuj połączenie”, wpisz hasło aplikacji Google i ponów test.';
            }
            if (str_contains($description, 'auth') || str_contains($description, 'credential')) {
                return 'Serwer odrzucił login lub hasło. Wybierz „Edytuj połączenie” i popraw dane logowania.';
            }
            if (str_contains($description, 'certificate')) {
                return 'Nie można potwierdzić certyfikatu serwera. Sprawdź adres serwera i szyfrowanie połączenia.';
            }
        } while ($error = $error->getPrevious());

        return 'Nie udało się połączyć. Wybierz „Edytuj połączenie” i sprawdź adres serwera, port oraz szyfrowanie.';
    }

    public function importRange(Request $r, OrderMailbox $mailbox)
    {
        $this->check($r);
        $data = $r->validate(['import_from' => 'required|date_format:Y-m-d', 'import_until' => 'nullable|date_format:Y-m-d|after_or_equal:import_from', 'enabled' => 'nullable|boolean', 'action' => 'required|in:save,fetch']);
        $mailbox->update(['import_from' => $data['import_from'], 'import_until' => $data['import_until'] ?? null, 'enabled' => $r->boolean('enabled'), 'sync_status' => null]);
        if ($data['action'] === 'fetch') {
            if (! config('orders.real_mail') || ! $mailbox->senderRules()->where('enabled', true)->exists()) {
                return $this->backToMailbox($mailbox)->with('error', 'Zapisano zakres. Do pobrania potrzebne są włączone połączenia i aktywna reguła nadawcy.');
            }
            app(OrderMailSync::class)->request($mailbox, ! $mailbox->enabled);
        }

        return $this->backToMailbox($mailbox)->with('success', $data['action'] === 'fetch' ? 'Zapisano zakres i zlecono pobranie wyłącznie wiadomości z tego okresu.' : 'Zapisano zakres pobierania.');
    }

    public function sync(Request $r, OrderMailbox $mailbox)
    {
        $this->check($r);
        if (! config('orders.real_mail') || ! $mailbox->enabled) {
            return $this->backToMailbox($mailbox)->with('error', 'Najpierw włącz połączenia pocztowe i odbiór tej skrzynki.');
        }
        if (! $mailbox->senderRules()->where('enabled', true)->exists()) {
            return $this->backToMailbox($mailbox)->with('error', 'Dodaj co najmniej jedną aktywną regułę klienta. Bez niej żadna wiadomość nie zostanie pobrana.');
        }
        if (! $mailbox->import_from) {
            return $this->backToMailbox($mailbox)->with('error', 'Najpierw ustaw datę początkową pobierania.');
        }
        app(OrderMailSync::class)->request($mailbox);

        return $this->backToMailbox($mailbox)->with('success', 'Zlecono pobranie wiadomości od nadawców z aktywnych reguł. Wynik pojawi się w sekcji „Ostatnie pobranie”.');
    }
}
