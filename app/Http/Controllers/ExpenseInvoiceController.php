<?php

namespace App\Http\Controllers;

use App\Models\CompanySettings;
use App\Models\ExpenseInvoice;
use App\Models\Project;
use App\Models\User;
use App\Services\AuditorAccessService;
use App\Services\ExpenseScan;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ExpenseInvoiceController extends Controller
{
    private function accounting(User $user): bool
    {
        return $user->hasRole('superadmin') || $user->can('expenses.accounting');
    }

    private function access(User $user): void
    {
        abort_if($user->hasAnyRole(['client_admin', 'client_user']), 403);
        abort_unless($this->accounting($user) || $user->can('expenses.use'), 403);
    }

    private function visible(User $user): Builder
    {
        $query = ExpenseInvoice::query();
        if (! $this->accounting($user)) {
            $query->where(fn ($q) => $q->where('owner_id', $user->id)->orWhere(fn ($pool) => $pool->where('is_unassigned', true)->whereNull('owner_id')));
        }

        return $query;
    }

    public function index(Request $request)
    {
        $this->access($request->user());
        $accounting = $this->accounting($request->user());
        $tab = $request->input('tab', 'own');
        abort_unless(in_array($tab, $accounting ? ['own', 'pool', 'all'] : ['own', 'pool'], true), 403);
        $query = $this->visible($request->user())->with('owner')->select('expense_invoices.*')->selectRaw(ExpenseInvoice::PAYMENT_LABEL_SQL.' AS payment_label');
        if ($tab === 'own') {
            $query->where('owner_id', $request->user()->id);
        } elseif ($tab === 'pool') {
            $query->where('is_unassigned', true)->whereNull('owner_id');
        }
        $filters = $request->validate([
            'amount_from' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'amount_to' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'project_id' => ['nullable', 'integer', 'min:1'],
            'month' => ['nullable', 'date_format:Y-m'], 'search' => ['nullable', 'string', 'max:100'], 'workflow' => ['nullable', Rule::in([...array_keys(ExpenseInvoice::WORKFLOW), 'pending'])]]);
        foreach (['gross_amount' => 'amount', 'purchase_date' => 'date'] as $column => $prefix) {
            $from = $filters[$prefix.'_from'] ?? null;
            $to = $filters[$prefix.'_to'] ?? null;
            if ($from !== null && $to !== null) {
                if ($from > $to) {
                    throw ValidationException::withMessages([$prefix.'_to' => 'Wartość końcowa nie może być mniejsza od początkowej.']);
                }
                if ($prefix === 'date') {
                    $query->whereDate($column, '>=', $from)->whereDate($column, '<=', $to);
                } else {
                    $query->whereBetween($column, [$from, $to]);
                }
            } elseif ($from !== null || $to !== null) {
                if ($prefix === 'date') {
                    $query->whereDate($column, $from ?? $to);
                } else {
                    $query->where($column, $from ?? $to);
                }
            }
        }
        if (! empty($filters['project_id'])) {
            $query->where('project_id', $filters['project_id']);
        }
        if (! empty($filters['workflow'])) {
            $query->whereIn('workflow_status', $filters['workflow'] === 'pending'
                ? ($accounting ? ['new', 'disputed'] : ['settled', 'returned'])
                : [$filters['workflow']]);
        }
        if (! empty($filters['month'])) {
            $start = Carbon::createFromFormat('Y-m-d', $filters['month'].'-01');
            $query->whereBetween('purchase_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()]);
        }
        if (! empty($filters['search'])) {
            $search = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['search']).'%';
            $query->where(function ($q) use ($search) {
                foreach (['invoice_number', 'wz_number', 'ksef_number', 'supplier_name', 'supplier_nip', 'owner_name', 'cost_center', 'paid_by', 'description'] as $field) {
                    $q->orWhere($field, 'like', $search);
                }
            });
        }
        $workflowLabels = ExpenseInvoice::WORKFLOW;
        if ($accounting) {
            $workflowLabels['closed'] = 'Rozliczono';
        }
        $sorts = ['id', 'purchase_date', 'invoice_number', 'ksef_number', 'wz_number', 'supplier_name', 'net_amount', 'gross_amount', 'owner_name', 'payment_method', 'payment_source', 'payment_status', 'workflow_status', 'paid_by', 'cost_center', 'description', 'payment_label'];
        $sort = in_array($request->input('table_sort'), $sorts, true) ? $request->input('table_sort') : 'purchase_date';
        $direction = $request->input('table_direction') === 'asc' ? 'asc' : 'desc';
        if ($request->input('table_sort') === 'status') {
            $query->orderByRaw("CASE WHEN settled_at IS NOT NULL THEN 'Rozliczona' WHEN is_unassigned = true THEN 'Do przypisania' ELSE 'Do rozliczenia' END ".$direction);
        } else {
            $labels = ['payment_method' => ExpenseInvoice::METHODS, 'payment_source' => ExpenseInvoice::SOURCES, 'payment_status' => ExpenseInvoice::PAYMENTS, 'workflow_status' => $workflowLabels];
            if (isset($labels[$sort])) {
                $expression = $sort === 'payment_status' ? "CASE WHEN settled_at IS NOT NULL THEN 'Rozliczona — zamknięta' ELSE CASE ".$sort : 'CASE '.$sort;
                $bindings = [];
                foreach ($labels[$sort] as $key => $label) {
                    $expression .= ' WHEN ? THEN ?';
                    $bindings[] = $key;
                    $bindings[] = $label;
                }
                $query->orderByRaw($expression.' ELSE NULL END'.($sort === 'payment_status' ? ' END' : '').' '.$direction, $bindings);
            } else {
                $query->orderBy($sort, $direction);
            }
        }
        $invoices = $query->orderBy('id', $direction)->paginate(30)->withQueryString();

        if ($request->header('X-Expense-Results') === '1') {
            return view('expenses.results', compact('invoices', 'accounting', 'tab', 'workflowLabels'));
        }

        $filterProjects = Project::query()->whereIn('id', $this->visible($request->user())
            ->when($tab === 'own', fn ($q) => $q->where('owner_id', $request->user()->id))
            ->when($tab === 'pool', fn ($q) => $q->where('is_unassigned', true)->whereNull('owner_id'))
            ->select('project_id'))->orderBy('number')->get(['id', 'number', 'name']);

        $poolCount = ExpenseInvoice::where('is_unassigned', true)->whereNull('owner_id')->count();

        return view('expenses.index', compact('invoices', 'accounting', 'tab', 'workflowLabels', 'poolCount', 'filterProjects'));
    }

    public function create(Request $request)
    {
        $this->access($request->user());

        abort_if($request->boolean('accounting_entry') && ! $this->accounting($request->user()), 403);

        return $this->form($request, new ExpenseInvoice(['purchase_date' => today(), 'payment_method' => 'unknown', 'payment_source' => 'unknown', 'payment_status' => 'unknown']));
    }

    public function pending(Request $request)
    {
        $this->access($request->user());

        return response()->json(['count' => ExpenseInvoice::pendingWorkflowCount($request->user(), $this->accounting($request->user()))])->header('Cache-Control', 'private, no-store');
    }

    public function edit(Request $request, ExpenseInvoice $invoice)
    {
        $this->access($request->user());
        abort_unless($this->visible($request->user())->whereKey($invoice->id)->exists(), 404);

        $accountingView = $request->input('tab') === 'all';
        if (! $invoice->isExcelImport() && $request->isMethod('GET') && $invoice->workflow_status === 'new' && $this->accounting($request->user()) && ($accountingView || $invoice->owner_id !== $request->user()->id) && ! $request->session()->has('support_user_preview')
            && ! str_contains($request->header('Sec-Purpose', '').$request->header('Purpose', ''), 'prefetch')) {
            DB::transaction(function () use ($request, &$invoice, $accountingView): void {
                $invoice = ExpenseInvoice::lockForUpdate()->findOrFail($invoice->id);
                if ($invoice->workflow_status === 'new' && ($accountingView || $invoice->owner_id !== $request->user()->id)) {
                    $invoice->recordWorkflow('read', $request->user());
                    $invoice->revision++;
                    $invoice->save();
                }
            });
        }

        return $this->form($request, $invoice);
    }

    private function form(Request $request, ExpenseInvoice $invoice)
    {
        $accounting = $this->accounting($request->user());
        $editable = ! $invoice->settled_at && ($accounting || ! $invoice->exists || $invoice->owner_id === $request->user()->id);
        $accountingEntry = ! $invoice->exists && $request->boolean('accounting_entry');
        $manageOwner = $accountingEntry || ($invoice->exists && $accounting && $invoice->owner_id !== $request->user()->id);
        $employees = User::where('is_active', true)->whereHas('roles')->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['client_admin', 'client_user']))->orderBy('name')->get(['id', 'name']);
        $projects = $this->expenseProjects($request->user())->orderBy('name')->get(['id', 'name', 'number']);
        $invoice->load('attachments');

        return view('expenses.form', compact('invoice', 'accounting', 'editable', 'employees', 'projects', 'accountingEntry', 'manageOwner'));
    }

    private function expenseProjects(User $user): Builder
    {
        $query = Project::query();
        if (! CompanySettings::moduleIsEnabled('projects')) {
            return $query->whereRaw('1 = 0');
        }
        if (app(AuditorAccessService::class)->hasFullViewAccess($user)) {
            return $query;
        }

        return $query->where(fn ($projects) => $projects->where('manager_id', $user->id)
            ->orWhereHas('members', fn ($members) => $members->whereKey($user->id)));
    }

    private function simpleData(Request $request, ?ExpenseInvoice $invoice): array
    {
        $user = $request->user();
        $accountingEntry = ! $invoice && $request->boolean('accounting_entry');
        $optionalPayment = $accountingEntry || $invoice?->payment_status === 'unknown';
        $data = $request->validate([
            'purchase_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'invoice_number' => ['nullable', 'string', 'max:255'],
            'gross_amount' => ['required', 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'],
            'paid_by' => ['nullable', 'string', 'max:255'],
            'project_id' => ['nullable', 'integer'],
            'cost_center' => ['nullable', 'string', 'max:255'],
            'payment_choice' => [$optionalPayment ? 'nullable' : 'required', Rule::in($invoice && ! $invoice->simple_entry ? ['personal', 'company', 'unpaid', 'unchanged'] : ['personal', 'company', 'unpaid'])],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);
        $projectId = $data['project_id'] ?? null;
        if ($projectId && (int) $projectId !== (int) $invoice?->project_id) {
            $project = $this->expenseProjects($user)->find($projectId);
            if (! $project) {
                throw ValidationException::withMessages(['project_id' => 'Wybierz dostępny projekt.']);
            }
            $data['cost_center'] = mb_substr(trim($project->number.' · '.$project->name), 0, 255);
        } elseif ($projectId) {
            $data['cost_center'] = $invoice->cost_center;
        }
        $choice = $data['payment_choice'] ?? null;
        unset($data['payment_choice']);
        $data['simple_entry'] = $choice !== 'unchanged';
        $data['project_id'] = $projectId;
        if ($choice !== 'unchanged') {
            $data['payment_source'] = in_array($choice, ['personal', 'company'], true) ? $choice : 'unknown';
            $data['payment_status'] = match ($choice) {
                null => 'unknown',
                'unpaid' => 'unpaid',
                default => 'paid',
            };
        }
        if ($choice === 'unpaid') {
            $data['paid_by'] = null;
        } elseif (! array_key_exists('paid_by', $data) && ! $invoice && ! $accountingEntry) {
            $data['paid_by'] = $user->name;
        }
        if ($accountingEntry) {
            $request->mergeIfMissing(['owner_mode' => 'pool']);
        }
        if (($accountingEntry || ($invoice && $this->accounting($user) && $invoice->owner_id !== $user->id)) && $request->has('owner_mode')) {
            $ownerData = $request->validate([
                'owner_mode' => ['required', Rule::in(['user', 'manual', 'pool'])],
                'owner_id' => ['nullable', 'required_if:owner_mode,user', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at')->where('is_active', true)],
                'owner_name' => ['nullable', 'required_if:owner_mode,manual', 'string', 'max:255'],
            ]);
            $owner = $ownerData['owner_mode'] === 'user' ? User::findOrFail($ownerData['owner_id']) : null;
            abort_if($owner && ($owner->roles->isEmpty() || $owner->hasAnyRole(['client_admin', 'client_user'])), 422, 'Wybierz pracownika.');
            $data['owner_id'] = $owner?->id;
            $data['owner_name'] = $ownerData['owner_mode'] === 'manual' ? $ownerData['owner_name'] : $owner?->name;
            $data['is_unassigned'] = $ownerData['owner_mode'] === 'pool';
        }
        if (! $invoice) {
            $data += ['supplier_name' => '—', 'payment_method' => 'unknown', 'owner_id' => $user->id, 'owner_name' => $user->name, 'is_unassigned' => false];
        }

        return $data;
    }

    private function data(Request $request, ?ExpenseInvoice $invoice = null): array
    {
        if ($request->boolean('simple_entry') || $invoice?->simple_entry) {
            return $this->simpleData($request, $invoice);
        }
        $user = $request->user();
        $manageOwner = $this->accounting($user) && ($invoice ? $invoice->owner_id !== $user->id : $request->boolean('accounting_entry'));
        $rules = [
            'purchase_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'invoice_number' => ['nullable', 'string', 'max:255'],
            'ksef_number' => ['nullable', 'string', 'max:100', Rule::unique('expense_invoices', 'ksef_number')->ignore($invoice?->id)], 'wz_number' => ['nullable', 'string', 'max:255'],
            'supplier_name' => ['required', 'string', 'max:255'], 'supplier_nip' => ['nullable', 'string', 'max:20'],
            'net_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'],
            'gross_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'],
            'vat_rate' => ['nullable', Rule::in(['0', '5', '8', '23', '0.00', '5.00', '8.00', '23.00'])],
            'payment_method' => ['required', Rule::in(array_keys(ExpenseInvoice::METHODS))],
            'payment_source' => ['required', Rule::in(array_keys(ExpenseInvoice::SOURCES))],
            'payment_status' => ['required', Rule::in(array_keys(ExpenseInvoice::PAYMENTS))],
            'paid_by' => ['nullable', 'string', 'max:255'], 'cost_center' => ['nullable', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:5000'],
        ];
        if ($request->filled('net_amount')) {
            $rules['gross_amount'][] = 'gte:net_amount';
        }
        if ($invoice) {
            $rules['revision'] = ['required', 'integer', 'min:1'];
        }
        if ($manageOwner) {
            $rules['owner_mode'] = ['nullable', Rule::in(['user', 'manual', 'pool'])];
            $rules['owner_name'] = ['nullable', 'string', 'max:255', 'required_if:owner_mode,manual'];
            $rules['owner_id'] = ['nullable', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at')->where('is_active', true)];
            $rules['accounting_note'] = ['nullable', 'string', 'max:5000'];
        }
        $data = $request->validate($rules);
        if ($manageOwner) {
            $mode = $data['owner_mode'] ?? (! empty($data['owner_id']) ? 'user' : 'pool');
            if ($mode === 'user') {
                $request->validate(['owner_id' => ['required', 'integer']]);
            }
            $owner = $mode === 'user' && ! empty($data['owner_id']) ? User::findOrFail($data['owner_id']) : null;
            abort_if($owner && ($owner->roles->isEmpty() || $owner->hasAnyRole(['client_admin', 'client_user'])), 422, 'Wybierz pracownika.');
            $data['owner_id'] = $owner?->id;
            $data['owner_name'] = $mode === 'manual' ? $data['owner_name'] : $owner?->name;
            $data['is_unassigned'] = $mode === 'pool';
        } elseif (! $invoice) {
            $data['owner_id'] = $request->user()->id;
            $data['owner_name'] = $request->user()->name;
            $data['is_unassigned'] = false;
        }
        if ($data['payment_status'] === 'settled') {
            abort_if($invoice?->isExcelImport(), 409, 'Faktura z Excela jest poza obiegiem rozliczenia.');
            abort_unless($this->accounting($request->user()), 403);
            abort_if($invoice && ($invoice->owner_id === $request->user()->id || ($data['owner_id'] ?? null) === $request->user()->id), 403);
            if (! $invoice || $invoice->workflow_status !== null) {
                throw ValidationException::withMessages(['payment_status' => 'Użyj przycisku „Rozlicz fakturę”.']);
            }
            $request->validate([
                'gross_amount' => ['required', 'numeric'],
                'payment_method' => [Rule::notIn(['unknown'])],
                'payment_source' => [Rule::notIn(['unknown'])],
                'paid_by' => ['required', 'string'],
            ], [
                'gross_amount.required' => 'Przed zamknięciem wpisz kwotę brutto.',
                'payment_method.not_in' => 'Przed zamknięciem wybierz sposób płatności.',
                'payment_source.not_in' => 'Przed zamknięciem wybierz źródło środków.',
                'paid_by.required' => 'Przed zamknięciem wpisz, kto zapłacił.',
            ]);
            if ($data['is_unassigned'] ?? false) {
                throw ValidationException::withMessages(['owner_id' => 'Przed zamknięciem wybierz lub wpisz kupującego.']);
            }
            $data['settled_at'] = now();
            $data['settled_by'] = $request->user()->id;
        }
        unset($data['revision'], $data['owner_mode']);

        return $data;
    }

    public function store(Request $request)
    {
        $this->access($request->user());
        abort_if($request->boolean('accounting_entry') && ! $this->accounting($request->user()), 403);
        $invoice = new ExpenseInvoice($this->data($request) + ['created_by' => $request->user()->id]);
        $invoice->recordWorkflow('new', $request->user());
        $this->persistAttachments($request, $invoice);

        return redirect()->route('expenses.index', $request->boolean('accounting_entry') ? ['tab' => 'all'] : [])->with('success', 'Zakup został zapisany.');
    }

    public function update(Request $request, ExpenseInvoice $invoice)
    {
        $this->access($request->user());
        DB::transaction(function () use ($request, $invoice): void {
            $current = ExpenseInvoice::lockForUpdate()->findOrFail($invoice->id);
            abort_if($current->settled_at, 403, 'Rozliczona faktura jest zamknięta do edycji.');
            abort_unless($this->accounting($request->user()) || ($current->owner_id === $request->user()->id && ! $current->settled_at && ! $current->is_unassigned), 403);
            $data = $this->data($request, $current);
            if ($current->isExcelImport() && array_key_exists('accounting_note', $data)
                && preg_match('/Import-ID: excel-costs-v1:[^\s]+/', $current->accounting_note, $marker)
                && ! str_contains($data['accounting_note'] ?? '', $marker[0])) {
                $data['accounting_note'] = trim(($data['accounting_note'] ?? '')."\n".$marker[0]);
            }
            abort_unless($current->revision === (int) $request->input('revision'), 409, 'Faktura została zmieniona. Odśwież stronę.');
            abort_if($current->settled_at && (($data['owner_id'] ?? $current->owner_id) !== $current->owner_id || ($data['is_unassigned'] ?? false)), 422, 'Rozliczonej faktury nie można ponownie publikować ani przypisywać.');
            $current->fill($data);
            if ($current->workflow_status === 'returned' && $current->owner_id === $request->user()->id && ! $current->is_unassigned) {
                $current->recordWorkflow('new', $request->user());
            }
            $current->revision++;
            $current->save();
        });

        $tabs = $this->accounting($request->user()) ? ['own', 'pool', 'all'] : ['own', 'pool'];
        $tab = $request->input('tab', 'own');

        return redirect()->route('expenses.index', ['tab' => in_array($tab, $tabs, true) ? $tab : 'own'])
            ->with('success', 'Dane zostały zapisane.');
    }

    public function claim(Request $request, ExpenseInvoice $invoice)
    {
        $this->access($request->user());
        $request->validate(['confirm' => ['required', 'accepted']]);
        DB::transaction(function () use ($request, $invoice): void {
            $current = ExpenseInvoice::lockForUpdate()->findOrFail($invoice->id);
            abort_unless($current->is_unassigned && $current->owner_id === null && ! $current->settled_at, 409, 'Ta faktura nie jest już dostępna do przypisania.');
            $current->forceFill(['owner_id' => $request->user()->id, 'owner_name' => $request->user()->name, 'is_unassigned' => false, 'revision' => $current->revision + 1])->save();
        });

        return redirect()->route('expenses.edit', $invoice)->with('success', 'Faktura została przypisana do Ciebie i zniknęła ze wspólnej listy.');
    }

    public function settle(Request $request, ExpenseInvoice $invoice)
    {
        $this->access($request->user());
        abort_unless($this->accounting($request->user()), 403);
        $request->validate(['confirm' => ['required', 'accepted'], 'revision' => ['required', 'integer']]);
        DB::transaction(function () use ($invoice, $request): void {
            $current = ExpenseInvoice::lockForUpdate()->findOrFail($invoice->id);
            abort_if($current->owner_id === $request->user()->id, 403);
            abort_if($current->isExcelImport(), 409, 'Faktura z Excela jest poza obiegiem rozliczenia.');
            abort_unless($current->workflow_status === null, 409, 'Użyj nowego obiegu rozliczenia.');
            abort_unless($current->owner_id && ! $current->is_unassigned && ! $current->settled_at && $current->revision === (int) $request->input('revision'), 409, 'Faktura jest nieprzypisana, rozliczona lub została zmieniona.');
            abort_unless($current->gross_amount !== null && $current->payment_status !== 'unknown' && $current->payment_method !== 'unknown' && $current->payment_source !== 'unknown' && filled($current->paid_by), 422, 'Uzupełnij kwotę brutto, status i sposób płatności, źródło środków oraz osobę płacącą.');
            $current->forceFill(['settled_at' => now(), 'settled_by' => $request->user()->id, 'revision' => $current->revision + 1])->save();
        });

        return back()->with('success', 'Faktura została oznaczona jako rozliczona.');
    }

    public function workflow(Request $request, ExpenseInvoice $invoice)
    {
        $user = $request->user();
        $this->access($user);
        $data = $request->validate([
            'action' => ['required', Rule::in(['read', 'settled', 'returned', 'disputed', 'closed'])],
            'revision' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:1000', 'required_if:action,returned,disputed'],
            'settlement_method' => ['required_if:action,settled', Rule::in(array_keys(ExpenseInvoice::SETTLEMENT_METHODS))],
        ]);
        $action = $data['action'];
        $accountingView = $request->input('tab') === 'all';
        $forAccounting = in_array($action, ['read', 'settled', 'returned'], true);
        abort_unless($forAccounting ? $this->accounting($user) : $invoice->owner_id === $user->id, 403);

        DB::transaction(function () use ($invoice, $user, $action, $forAccounting, $data, $accountingView): void {
            $current = ExpenseInvoice::lockForUpdate()->findOrFail($invoice->id);
            abort_if($current->isExcelImport(), 409, 'Faktura z Excela jest poza obiegiem rozliczenia.');
            abort_unless($forAccounting ? ($accountingView || $current->owner_id !== $user->id) : $current->owner_id === $user->id, 403);
            abort_unless($current->revision === (int) $data['revision'], 409, 'Faktura została zmieniona. Odśwież stronę.');
            abort_unless($action === 'read' || ($current->owner_id && ! $current->is_unassigned), 409, 'Najpierw przypisz fakturę do pracownika.');
            $allowed = match ($action) {
                'read' => $current->workflow_status === 'new',
                'settled', 'returned' => in_array($current->workflow_status, ['read', 'disputed'], true) || ($current->workflow_status === null && ! $current->settled_at),
                default => $current->workflow_status === 'settled',
            };
            abort_unless($allowed, 409, 'Ta czynność jest niedostępna w bieżącym statusie.');

            if ($action === 'settled') {
                if ($data['settlement_method'] !== 'none' && $current->gross_amount === null) {
                    throw ValidationException::withMessages([
                        'settlement_method' => 'W danych faktury brakuje kwoty brutto.',
                    ]);
                }
                $current->forceFill(['settled_at' => now(), 'settled_by' => $user->id, 'settlement_method' => $data['settlement_method'], 'settlement_amount' => $data['settlement_method'] === 'none' ? '0.00' : $current->gross_amount]);
            } elseif ($action === 'returned') {
                $current->forceFill(['settled_at' => null, 'settled_by' => null, 'settlement_amount' => null, 'settlement_method' => null]);
            }
            $current->recordWorkflow($action, $user, $data['note'] ?? null);
            $current->revision++;
            $current->save();
        });

        if ($request->boolean('from_list')) {
            $tabs = $this->accounting($user) ? ['own', 'pool', 'all'] : ['own', 'pool'];
            $tab = $request->input('tab');
            $tab = in_array($tab, $tabs, true) ? $tab : 'own';

            return redirect()->route('expenses.index', ['tab' => $tab])->with('success', 'Status: '.ExpenseInvoice::WORKFLOW[$action].'.');
        }

        return redirect()->route('expenses.edit', ['invoice' => $invoice] + ($request->input('tab') === 'all' && $this->accounting($user) ? ['tab' => 'all'] : []))->with('success', 'Status: '.ExpenseInvoice::WORKFLOW[$action].'.');
    }

    public function reopen(Request $request, ExpenseInvoice $invoice)
    {
        $this->access($request->user());
        abort_unless($this->accounting($request->user()), 403);
        $request->validate(['revision' => ['required', 'integer'], 'confirm' => ['required', 'accepted']]);
        DB::transaction(function () use ($request, $invoice): void {
            $current = ExpenseInvoice::lockForUpdate()->findOrFail($invoice->id);
            abort_if($current->isExcelImport(), 409, 'Faktura z Excela jest poza obiegiem rozliczenia.');
            abort_unless($current->revision === (int) $request->input('revision'), 409, 'Faktura została zmieniona. Odśwież stronę.');
            abort_unless($current->settled_at || in_array($current->workflow_status, ['settled', 'closed'], true), 409);
            $current->forceFill(['settled_at' => null, 'settled_by' => null, 'settlement_amount' => null, 'settlement_method' => null]);
            $current->recordWorkflow('new', $request->user(), 'Cofnięto rozliczenie. Faktura ponownie do rozliczenia.');
            $current->revision++;
            $current->save();
        });

        return redirect()->route('expenses.edit', ['invoice' => $invoice, 'tab' => 'all'])->with('success', 'Rozliczenie cofnięte. Możesz edytować fakturę i rozpocząć jej obieg od nowa.');
    }

    public function uploadAttachments(Request $request, ExpenseInvoice $invoice)
    {
        $this->access($request->user());
        abort_unless($this->accounting($request->user()) || $invoice->owner_id === $request->user()->id, 403);
        $request->validate(['attachments' => ['required', 'array', 'min:1', 'max:10']]);
        $this->persistAttachments($request, $invoice);

        return back()->with('success', 'Załączniki zostały dodane do faktury.');
    }

    private function persistAttachments(Request $request, ExpenseInvoice $invoice): void
    {
        $request->validate([
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
        ]);
        $paths = [];
        try {
            DB::transaction(function () use ($request, $invoice, &$paths): void {
                if ($invoice->exists) {
                    $current = ExpenseInvoice::lockForUpdate()->findOrFail($invoice->id);
                    abort_unless($this->accounting($request->user()) || $current->owner_id === $request->user()->id, 403);
                } else {
                    $invoice->save();
                }
                foreach ($request->file('attachments', []) as $file) {
                    $path = $file->store('documents/expense-invoices/'.$invoice->id, 'local');
                    if ($path === false) {
                        throw new \RuntimeException('Nie udało się zapisać załącznika.');
                    }
                    $paths[] = $path;
                    $invoice->attachments()->create([
                        'uploaded_by' => $request->user()->id,
                        'path' => $path,
                        'name' => mb_substr($file->getClientOriginalName(), 0, 255),
                        'mime_type' => $file->getMimeType(),
                    ]);
                }
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($paths);
            throw $exception;
        }
    }

    public function attachment(Request $request, ExpenseInvoice $invoice, int $attachment)
    {
        $this->access($request->user());
        abort_unless($this->accounting($request->user()) || $invoice->owner_id === $request->user()->id, 403);
        $file = $invoice->attachments()->findOrFail($attachment);
        abort_unless(Storage::disk('local')->exists($file->path), 404);

        return Storage::disk('local')->download($file->path, $file->name, ['Content-Type' => $file->mime_type, 'X-Content-Type-Options' => 'nosniff']);
    }

    public function destroy(Request $request, ExpenseInvoice $invoice)
    {
        $this->access($request->user());
        $request->validate(['confirm' => ['required', 'accepted'], 'revision' => ['required', 'integer', 'min:1']]);
        DB::transaction(function () use ($request, $invoice): void {
            $current = ExpenseInvoice::lockForUpdate()->findOrFail($invoice->id);
            abort_unless($current->canBeDeletedBy($request->user(), $this->accounting($request->user())), 403);
            abort_unless($current->revision === (int) $request->input('revision'), 409, 'Faktura została zmieniona. Odśwież stronę przed usunięciem.');
            $current->forceFill(['deleted_by' => $request->user()->id, 'revision' => $current->revision + 1])->save();
            $current->delete();
        });

        return redirect()->route('expenses.index', ['tab' => $this->accounting($request->user()) ? 'all' : 'own'])->with('success', 'Faktura została usunięta z rejestru.');
    }

    public function scan(Request $request, ExpenseScan $scanner)
    {
        $this->access($request->user());
        $request->validate(['photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);
        $file = $request->file('photo');
        try {
            return response()->json(['proposal' => $scanner->read($file, $request->user()), 'notice' => 'Sprawdź propozycję przed zapisaniem. Zdjęcie nie jest przechowywane.']);
        } finally {
            if (is_file($file->getRealPath())) {
                unlink($file->getRealPath());
            }
        }
    }
}
