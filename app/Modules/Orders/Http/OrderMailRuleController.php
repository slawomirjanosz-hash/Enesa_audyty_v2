<?php

namespace App\Modules\Orders\Http;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Orders\Models\OrderMailbox;
use App\Modules\Orders\Models\OrderSenderRule;
use App\Modules\Orders\Services\OrderAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderMailRuleController extends Controller
{
    private function check(Request $request): void
    {
        abort_unless(app(OrderAccess::class)->manageMailRules($request->user()), 403);
    }

    private function companies()
    {
        return Company::where('company_type', 'client')->where('is_owner', false)->whereNull('archived_at');
    }

    public function index(Request $request)
    {
        $this->check($request);
        $filters = $request->validate(['q' => 'nullable|string|max:255', 'mailbox_id' => 'nullable|integer', 'company_id' => 'nullable|integer', 'status' => 'nullable|in:active,paused',
            'sort' => 'nullable|in:client,sender,mailbox,owner,rate,status', 'direction' => 'nullable|in:asc,desc']);
        $rules = OrderSenderRule::select('legal_sender_rules.*')->join('legal_mailboxes', 'legal_mailboxes.id', '=', 'legal_sender_rules.mailbox_id')
            ->join('companies', 'companies.id', '=', 'legal_sender_rules.company_id')->leftJoin('users', 'users.id', '=', 'legal_sender_rules.owner_id')
            ->whereNull('legal_mailboxes.deleted_at')->where('companies.company_type', 'client')->where('companies.is_owner', false)
            ->with(['mailbox:id,email,enabled', 'company:id,name,archived_at', 'owner:id,name']);
        if ($request->filled('q')) {
            $term = '%'.$filters['q'].'%';
            $rules->where(fn ($query) => $query->where('legal_sender_rules.sender_email', 'like', $term)->orWhere('companies.name', 'like', $term)->orWhere('legal_mailboxes.email', 'like', $term));
        }
        foreach (['mailbox_id', 'company_id'] as $key) {
            if ($request->filled($key)) {
                $rules->where('legal_sender_rules.'.$key, $filters[$key]);
            }
        }
        if ($request->filled('status')) {
            $rules->where('legal_sender_rules.enabled', $filters['status'] === 'active');
        }
        $columns = ['client' => 'companies.name', 'sender' => 'legal_sender_rules.sender_email', 'mailbox' => 'legal_mailboxes.email', 'owner' => 'users.name', 'rate' => 'legal_sender_rules.hourly_rate_cents', 'status' => 'legal_sender_rules.enabled'];
        $rules->orderBy($columns[$filters['sort'] ?? 'client'], $filters['direction'] ?? 'asc')->orderBy('legal_sender_rules.id');

        return view('orders.rules', ['rules' => $rules->paginate(25)->withQueryString(), 'mailboxes' => OrderMailbox::orderBy('email')->get(['id', 'email', 'enabled'])]);
    }

    private function form(Request $request, OrderSenderRule $rule)
    {
        $request->validate(['company_id' => 'nullable|integer', 'mailbox_id' => 'nullable|integer', 'return_to' => 'nullable|in:rules,client']);
        if (! $rule->exists && $request->filled('company_id')) {
            $rule->company_id = $this->companies()->findOrFail($request->input('company_id'))->id;
        }
        if (! $rule->exists && $request->filled('mailbox_id')) {
            $rule->mailbox_id = OrderMailbox::findOrFail($request->input('mailbox_id'))->id;
        }
        if ($rule->exists) {
            abort_unless($rule->mailbox()->exists(), 404);
        }
        $mailboxes = OrderMailbox::orderBy('email')->get(['id', 'email', 'enabled']);
        $mailbox = $mailboxes->firstWhere('id', $rule->mailbox_id);
        $returnTo = $request->input('return_to', 'rules');
        $backUrl = $returnTo === 'client' && $this->companies()->whereKey($rule->company_id)->exists()
            ? route('orders.clients.show', $rule->company_id) : route('orders.rules.index');

        return view('orders.settings-rule', compact('rule', 'mailbox', 'mailboxes', 'returnTo', 'backUrl') + ['companies' => $this->companies()->orderBy('name')->get(), 'workers' => app(OrderAccess::class)->workers()]);
    }

    public function create(Request $request)
    {
        $this->check($request);

        return $this->form($request, new OrderSenderRule(['enabled' => true, 'hourly_rate_cents' => 0]));
    }

    public function edit(Request $request, OrderSenderRule $rule)
    {
        $this->check($request);

        return $this->form($request, $rule);
    }

    public function store(Request $request)
    {
        return $this->save($request, new OrderSenderRule);
    }

    public function update(Request $request, OrderSenderRule $rule)
    {
        return $this->save($request, $rule);
    }

    private function save(Request $request, OrderSenderRule $rule)
    {
        $this->check($request);
        if ($rule->exists) {
            abort_unless($rule->mailbox()->exists(), 404);
        }
        $request->validate(['sender_email' => 'required|string|max:255']);
        $request->merge(['sender_email' => mb_strtolower(trim((string) $request->input('sender_email')))]);
        $request->validate(['mailbox_id' => ['required', 'integer', Rule::exists('legal_mailboxes', 'id')->whereNull('deleted_at'), ...($rule->exists ? [Rule::in([$rule->mailbox_id])] : [])]]);
        $data = $request->validate([
            'sender_email' => ['required', 'email', 'max:255', Rule::unique('legal_sender_rules', 'sender_email')->where('mailbox_id', $request->integer('mailbox_id'))->ignore($rule->id)],
            'company_id' => 'required|integer', 'owner_id' => 'required|integer', 'hourly_rate' => ['nullable', 'regex:/^\d{1,7}([.,]\d{1,2})?$/D'],
            'enabled' => 'nullable|boolean', 'return_to' => 'nullable|in:rules,client',
        ], ['sender_email.unique' => 'Ten nadawca ma już regułę w tej skrzynce. Edytuj istniejącą regułę.']);
        if (! $this->companies()->whereKey($data['company_id'])->exists()) {
            throw ValidationException::withMessages(['company_id' => 'Wybierz aktywnego klienta.']);
        }
        if (! app(OrderAccess::class)->workers()->contains('id', (int) $data['owner_id'])) {
            throw ValidationException::withMessages(['owner_id' => 'Wybierz osobę z dostępem do zleceń.']);
        }
        $rule->fill(['mailbox_id' => $request->integer('mailbox_id'), 'sender_email' => $data['sender_email'], 'company_id' => $data['company_id'], 'owner_id' => $data['owner_id'],
            'hourly_rate_cents' => array_key_exists('hourly_rate', $data) ? (OrderController::cents($data['hourly_rate']) ?? 0) : ($rule->hourly_rate_cents ?? 0), 'enabled' => $request->boolean('enabled')]);
        $rule->save();

        return $this->back($request, $rule)->with('success', 'Zapisano regułę poczty. Zmiana dotyczy nowych wiadomości; wcześniejsze zlecenia i stawki pozostają bez zmian.');
    }

    public function status(Request $request, OrderSenderRule $rule)
    {
        $this->check($request);
        abort_unless($rule->mailbox()->exists(), 404);
        $request->validate(['enabled' => 'required|boolean', 'return_to' => 'nullable|in:rules,client']);
        $rule->update(['enabled' => $request->boolean('enabled')]);

        return $this->back($request, $rule)->with('success', $rule->enabled ? 'Włączono regułę nadawcy.' : 'Wstrzymano regułę. Nowe wiadomości od tego nadawcy nie będą pobierane.');
    }

    public function destroy(Request $request, OrderSenderRule $rule)
    {
        $this->check($request);
        abort_unless($rule->mailbox()->exists(), 404);
        $request->validate(['confirm_delete' => 'required|accepted', 'return_to' => 'nullable|in:rules,client']);
        $redirect = $this->back($request, $rule);
        $rule->delete();

        return $redirect->with('success', 'Usunięto regułę poczty. Zapisane wiadomości, zlecenia, dokumenty i historia pozostały zachowane.');
    }

    private function back(Request $request, OrderSenderRule $rule)
    {
        return $request->input('return_to') === 'client' && $this->companies()->whereKey($rule->company_id)->exists()
            ? redirect()->route('orders.clients.show', $rule->company_id) : redirect()->route('orders.rules.index');
    }

    public function legacyCreate(Request $request, OrderMailbox $mailbox)
    {
        $request->merge(['mailbox_id' => $mailbox->id]);

        return $this->create($request);
    }

    public function legacyEdit(Request $request, OrderMailbox $mailbox, OrderSenderRule $rule)
    {
        $this->check($request);
        abort_unless((int) $rule->mailbox_id === (int) $mailbox->id, 404);

        return $this->edit($request, $rule);
    }

    public function legacyStore(Request $request, OrderMailbox $mailbox)
    {
        $request->merge(['mailbox_id' => $mailbox->id]);

        return $this->store($request);
    }

    public function legacyUpdate(Request $request, OrderMailbox $mailbox, OrderSenderRule $rule)
    {
        $this->check($request);
        abort_unless((int) $rule->mailbox_id === (int) $mailbox->id, 404);
        $request->merge(['mailbox_id' => $mailbox->id]);

        return $this->update($request, $rule);
    }

    public function legacyStatus(Request $request, OrderMailbox $mailbox, OrderSenderRule $rule)
    {
        $this->check($request);
        abort_unless((int) $rule->mailbox_id === (int) $mailbox->id, 404);

        return $this->status($request, $rule);
    }
}
