<?php

namespace App\Modules\Orders\Http;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Document;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderAiSetting;
use App\Modules\Orders\Models\OrderEvent;
use App\Modules\Orders\Models\OrderSenderRule;
use App\Modules\Orders\Models\OrderTask;
use App\Modules\Orders\Services\MailReplyState;
use App\Modules\Orders\Services\OrderAccess;
use App\Modules\Orders\Services\OrderReplyComposer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function __construct(private OrderAccess $access) {}

    private function permission(Request $r, string $name = 'orders.view'): void
    {
        abort_unless($this->access->allowed($r->user(), $name), 403);
    }

    private function writable(Request $r, LegalOrder $order): void
    {
        $this->access->authorize($r->user(), $order);
        abort_if(in_array($order->status, ['completed', 'cancelled'], true), 422, 'Najpierw otwórz ponownie zlecenie.');
    }

    private function manageable(Request $r, LegalOrder $order): void
    {
        $this->access->authorize($r->user(), $order);
        abort_unless($this->access->manage($r->user(), $order), 403);
    }

    public static function cents(?string $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $parts = explode('.', str_replace(',', '.', $value));

        return ((int) $parts[0]) * 100 + (int) str_pad($parts[1] ?? '', 2, '0');
    }

    private function moneyRule(): array
    {
        return ['nullable', 'regex:/^\d{1,7}([.,]\d{1,2})?$/D'];
    }

    public function index(Request $r)
    {
        $this->permission($r);
        $r->validate(['q' => 'nullable|string|max:150', 'status' => ['nullable', Rule::in(array_keys(LegalOrder::STATUSES))], 'sort' => 'nullable|string', 'direction' => 'nullable|in:asc,desc']);
        $query = LegalOrder::visibleTo($r->user())->with(['company', 'owner'])->withCount('tasks');
        if ($r->filled('q')) {
            $query->where(fn ($q) => $q->where('title', 'like', '%'.$r->q.'%')->orWhereHas('company', fn ($c) => $c->where('name', 'like', '%'.$r->q.'%')));
        }
        if ($r->filled('status')) {
            $query->where('status', $r->status);
        }
        $sorts = ['id' => 'legal_orders.id', 'title' => 'title', 'client' => 'companies.name', 'owner' => 'users.name', 'status' => 'legal_orders.status', 'due_date' => 'due_date', 'tasks' => 'tasks_count'];
        $sort = $sorts[$r->input('sort', 'id')] ?? 'legal_orders.id';
        if ($sort === 'companies.name') {
            $query->leftJoin('companies', 'companies.id', '=', 'legal_orders.company_id')->select('legal_orders.*')->withCount('tasks');
        }
        if ($sort === 'users.name') {
            $query->leftJoin('users', 'users.id', '=', 'legal_orders.owner_id')->select('legal_orders.*')->withCount('tasks');
        }
        $orders = $query->orderBy($sort, $r->input('direction', 'desc'))->orderBy('legal_orders.id')->paginate(24)->withQueryString();

        return view('orders.index', ['orders' => $orders, 'statuses' => LegalOrder::STATUSES, 'canCreate' => $this->access->allowed($r->user(), 'orders.create')]);
    }

    public function create(Request $r)
    {
        $this->permission($r, 'orders.create');

        return view('orders.create', ['companies' => $this->companies($r)->orderBy('name')->get(), 'workers' => $this->access->workers()]);
    }

    private function companies(Request $r)
    {
        $q = Company::query()->where('company_type', 'client')->where('is_owner', false)->whereNull('archived_at');
        if (! $this->access->team($r->user()) && ! $this->access->manageMailRules($r->user())) {
            $q->whereHas('legalOrders', fn ($o) => $o->visibleTo($r->user()));
        }

        return $q;
    }

    public function store(Request $r)
    {
        $this->permission($r, 'orders.create');
        $data = $r->validate(['title' => 'required|string|max:255', 'description' => 'nullable|string|max:20000', 'company_id' => 'required|integer',
            'owner_id' => 'required|integer', 'due_date' => 'nullable|date_format:Y-m-d', 'hourly_rate' => $this->moneyRule()]);
        abort_unless($this->companies($r)->whereKey($data['company_id'])->exists(), 404);
        abort_unless($this->access->workers()->contains('id', (int) $data['owner_id']), 422, 'Wybierz aktywnego pracownika z dostępem do zleceń.');
        if (! $this->access->team($r->user())) {
            $data['owner_id'] = $r->user()->id;
        }
        $rate = $this->access->allowed($r->user(), 'orders.billing') ? self::cents($data['hourly_rate'] ?? null) : 0;
        unset($data['hourly_rate']);
        $order = DB::transaction(function () use ($data, $r, $rate) {
            $order = LegalOrder::create($data + ['created_by' => $r->user()->id, 'hourly_rate_cents' => $rate ?? 0]);
            OrderEvent::record($order, 'created', 'Utworzono zlecenie.', $r->user()->id);

            return $order;
        });

        return redirect()->route('orders.show', $order)->with('success', 'Utworzono zlecenie.');
    }

    public function show(Request $r, LegalOrder $order)
    {
        $this->access->authorize($r->user(), $order);

        return view('orders.show', $this->detail($r, $order));
    }

    public function messageUpdates(Request $r, LegalOrder $order)
    {
        $this->access->authorize($r->user(), $order);
        $data = $r->validate(['after' => 'required|integer|min:0']);
        $newMessages = $order->messages()->with('mailbox')->where('id', '>', $data['after'])->orderBy('id')->limit(30)->get();
        $ai = OrderAiSetting::configured();
        $deliveryMessages = $order->messages()->get(['id', 'direction', 'status', 'received_at', 'sent_at', 'created_at']);
        $replyPresenter = app(MailReplyState::class);
        $replyData = app(OrderReplyComposer::class)->viewData($r->user(), $order);

        return response()->json(['reply_html' => view('orders.reply-composer', $replyData)->render(), 'reply_state' => $replyPresenter->summarize($deliveryMessages),
            'delivery_states' => $deliveryMessages->where('direction', 'outgoing')->map(fn ($message) => ['id' => $message->id, 'status' => $message->status, 'confirmed' => $message->status === 'sent' && $message->sent_at !== null, 'label' => $replyPresenter->deliveryLabel($message)])->values(),
            'last_id' => $newMessages->max('id') ?? (int) $data['after'], 'total' => $order->messages()->count(),
            'html' => $newMessages->isEmpty() ? '' : view('orders.message-updates', ['newMessages' => $newMessages, 'order' => $order,
                'closed' => in_array($order->status, ['completed', 'cancelled'], true), 'canManage' => $this->access->manage($r->user(), $order),
                'aiAvailable' => $ai->enabled && $ai->ready(),
                'moveTargets' => LegalOrder::visibleTo($r->user())->whereKeyNot($order->id)->whereNotIn('status', ['completed', 'cancelled'])->latest('id')->limit(100)->get(),
            ])->render()])->header('Cache-Control', 'private, no-store');
    }

    private function detail(Request $r, LegalOrder $order): array
    {
        $order->load(['company', 'owner', 'members', 'caseDraft.document', 'tasks.assignee', 'tasks.surveys', 'tasks.draft.document', 'tasks.draft.sourceMessage.mailbox', 'times.user', 'times.task', 'events.user', 'proceedings', 'documents', 'messages.mailbox']);

        return ['order' => $order, 'workers' => $this->access->workers(), 'canManage' => $this->access->manage($r->user(), $order),
            'moveTargets' => LegalOrder::visibleTo($r->user())->whereKeyNot($order->id)->whereNotIn('status', ['completed', 'cancelled'])->latest('id')->limit(100)->get(),
            'aiAvailable' => (static function () {
                $ai = OrderAiSetting::configured();

                return $ai->enabled && $ai->ready();
            })(),
            'canBill' => $this->access->allowed($r->user(), 'orders.billing'), 'statuses' => LegalOrder::STATUSES, 'taskStatuses' => OrderTask::STATUSES];
    }

    public function update(Request $r, LegalOrder $order)
    {
        $this->manageable($r, $order);
        $data = $r->validate(['title' => 'required|string|max:255', 'description' => 'nullable|string|max:20000', 'status' => ['required', Rule::in(array_keys(LegalOrder::STATUSES))],
            'due_date' => 'nullable|date_format:Y-m-d', 'assessment' => 'nullable|string|max:15000', 'summary' => 'nullable|string|max:15000',
            'estimated_minutes' => 'nullable|integer|min:0|max:1000000', 'owner_id' => 'required|integer', 'members' => 'nullable|array', 'members.*' => 'integer',
            'hourly_rate' => $this->moneyRule(), 'fixed_amount' => $this->moneyRule()]);
        $ids = collect($data['members'] ?? [])->push((int) $data['owner_id'])->map(fn ($v) => (int) $v)->unique();
        abort_unless($ids->diff($this->access->workers()->pluck('id'))->isEmpty(), 422, 'Wybierz aktywnych pracowników z dostępem do zleceń.');
        // Only team managers may change the team or hand ownership to someone else.
        if (! $this->access->allowed($r->user(), 'orders.manage')) {
            abort_unless((int) $data['owner_id'] === $order->owner_id && $ids->sort()->values()->all() === $order->members->pluck('id')->push($order->owner_id)->unique()->sort()->values()->all(), 403);
        }
        DB::transaction(function () use ($r, $order, $data, $ids) {
            $order = LegalOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($data['status'] === 'completed') {
                if (! trim($data['summary'] ?? '')) {
                    throw ValidationException::withMessages(['summary' => 'Podaj podsumowanie przed zakończeniem zlecenia.']);
                }
                if ($order->tasks()->whereNotIn('status', ['completed', 'cancelled'])->exists()) {
                    throw ValidationException::withMessages(['status' => 'Zakończ lub anuluj otwarte zadania.']);
                }
            }
            $changes = $data;
            unset($changes['members'],$changes['hourly_rate'],$changes['fixed_amount']);
            if ($this->access->allowed($r->user(), 'orders.billing')) {
                $changes['hourly_rate_cents'] = self::cents($data['hourly_rate'] ?? null) ?? 0;
                $changes['fixed_amount_cents'] = self::cents($data['fixed_amount'] ?? null);
            }
            $changes['completed_at'] = $data['status'] === 'completed' ? ($order->completed_at ?? now()) : null;
            $order->fill($changes);
            $fieldLabels = ['title' => 'tytuł', 'description' => 'opis', 'status' => 'status', 'due_date' => 'termin planowany', 'assessment' => 'ocena zakresu', 'summary' => 'podsumowanie', 'estimated_minutes' => 'szacowany czas', 'owner_id' => 'prowadzący', 'hourly_rate_cents' => 'stawka godzinowa', 'fixed_amount_cents' => 'kwota końcowa', 'completed_at' => 'data zakończenia'];
            $changed = collect($order->getDirty())->keys()->map(fn ($field) => $fieldLabels[$field] ?? 'dane zlecenia')->implode(', ');
            $previous = $order->members()->pluck('users.id')->sort()->values()->all();
            $order->save();
            $order->members()->sync($ids->all());
            OrderEvent::record($order, 'updated', 'Zapisano zlecenie. Status: '.LegalOrder::STATUSES[$order->status].'. Zmienione pola: '.($changed ?: 'brak').($previous !== $ids->sort()->values()->all() ? '. Zmieniono skład zespołu.' : ''), $r->user()->id);
        });

        return back()->with('success', 'Zapisano zlecenie.');
    }

    public function destroy(Request $r, LegalOrder $order)
    {
        $this->manageable($r, $order);
        $r->validate(['confirm_delete' => 'required|accepted']);
        DB::transaction(function () use ($r, $order) {
            $current = LegalOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $current->messages()->whereIn('status', ['queued', 'sending'])->where('direction', 'outgoing')->update(['status' => 'failed']);
            OrderEvent::record($current, 'deleted', 'Usunięto zlecenie z aktywnego widoku.', $r->user()->id);
            $current->delete();
        });

        return redirect()->route('orders.index')->with('success', 'Usunięto zlecenie. Te same pobrane maile nie utworzą go ponownie.');
    }

    public function taskStore(Request $r, LegalOrder $order)
    {
        $this->writable($r, $order);
        $this->manageable($r, $order);
        $data = $this->taskData($r);
        $data['status'] = 'todo';
        if (! empty($data['assigned_to']) && (int) $data['assigned_to'] !== $order->owner_id && ! $order->members()->where('users.id', $data['assigned_to'])->exists()) {
            throw ValidationException::withMessages(['assigned_to' => 'Najpierw dodaj wykonawcę do zespołu zlecenia.']);
        }
        DB::transaction(function () use ($r, $order, $data) {
            $task = $order->tasks()->create($data);
            OrderEvent::record($order, 'task', 'Dodano zadanie: '.$task->title, $r->user()->id);
        });

        return back()->with('success', 'Dodano zadanie.');
    }

    private function taskData(Request $r): array
    {
        $data = $r->validate(['title' => 'required|string|max:255', 'description' => 'nullable|string|max:10000', 'assigned_to' => 'nullable|integer', 'due_date' => 'nullable|date_format:Y-m-d']);
        if (! empty($data['assigned_to'])) {
            abort_unless($this->access->workers()->contains('id', (int) $data['assigned_to']), 422, 'Nieprawidłowy wykonawca.');
        }

        return $data;
    }

    public function taskUpdate(Request $r, LegalOrder $order, OrderTask $task)
    {
        $this->writable($r, $order);
        abort_unless($task->legal_order_id === $order->id, 404);
        $manager = $this->access->manage($r->user(), $order);
        abort_unless($manager || $task->assigned_to === $r->user()->id, 403);
        $data = $r->validate(['status' => ['required', Rule::in(array_keys(OrderTask::STATUSES))], 'result' => 'nullable|string|max:10000']);
        if ($manager) {
            $data = array_merge($data, $this->taskData($r));
            $assignee = $data['assigned_to'] ?? null;
            if ($assignee && $assignee !== $order->owner_id && ! $order->members()->where('users.id', $assignee)->exists()) {
                throw ValidationException::withMessages(['assigned_to' => 'Najpierw dodaj wykonawcę do zespołu zlecenia.']);
            }
        } else {
            abort_if($task->status === 'proposed' || $data['status'] === 'proposed', 403);
        }
        if ($data['status'] === 'completed' && ! trim($data['result'] ?? '')) {
            throw ValidationException::withMessages(['result' => 'Opisz wynik wykonania zadania.']);
        }
        DB::transaction(function () use ($data, $task, $order, $r) {
            LegalOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_if(in_array($order->fresh()->status, ['completed', 'cancelled'], true), 422);
            $data['completed_at'] = $data['status'] === 'completed' ? ($task->completed_at ?? now()) : null;
            if ($data['status'] === 'in_progress' && ! $task->started_at) {
                $data['started_at'] = now();
            }
            $task->update($data);
            if ($task->status === 'in_progress' && in_array($order->status, ['new', 'assessment'], true)) {
                $order->update(['status' => 'active']);
            }
            OrderEvent::record($order, 'task', 'Zadanie „'.$task->title.'”: '.OrderTask::STATUSES[$task->status].($task->result ? '. Wynik: '.$task->result : ''), $r->user()->id);
        });

        return back()->with('success', 'Zapisano zadanie.');
    }

    public function taskDestroy(Request $r, LegalOrder $order, OrderTask $task)
    {
        $this->writable($r, $order);
        $this->manageable($r, $order);
        abort_unless($task->legal_order_id === $order->id, 404);
        $r->validate(['confirm_delete' => 'required|accepted']);
        DB::transaction(function () use ($r, $order, $task) {
            $locked = LegalOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_if(in_array($locked->status, ['completed', 'cancelled'], true), 422);
            $task = OrderTask::whereKey($task->id)->lockForUpdate()->firstOrFail();
            $task->delete();
            OrderEvent::record($locked, 'task_deleted', 'Usunięto zadanie „'.$task->title.'”. Stan: '.OrderTask::STATUSES[$task->status].'. Opis: '.($task->description ?? '').'. Wynik: '.($task->result ?? '').'. Zarejestrowany czas i dokumenty zachowano.', $r->user()->id);
        });

        return back()->with('success', 'Usunięto zadanie. Czas pracy, dokumenty i historia pozostały zachowane.');
    }

    public function time(Request $r, LegalOrder $order)
    {
        $this->writable($r, $order);
        $data = $r->validate(['legal_order_task_id' => 'nullable|integer', 'work_date' => 'required|date_format:Y-m-d|before_or_equal:today', 'minutes' => 'required|integer|min:1|max:1440', 'description' => 'required|string|max:5000']);
        if ($data['legal_order_task_id'] ?? null) {
            abort_unless($order->tasks()->whereKey($data['legal_order_task_id'])->exists(), 404);
        }
        DB::transaction(function () use ($order, $r, $data) {
            $locked = LegalOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_if(in_array($locked->status, ['completed', 'cancelled'], true), 422);
            $order->times()->create($data + ['user_id' => $r->user()->id, 'hourly_rate_cents' => $locked->hourly_rate_cents]);
            OrderEvent::record($order, 'time', 'Zarejestrowano '.$data['minutes'].' min: '.$data['description'], $r->user()->id);
        });

        return back()->with('success', 'Zapisano czas pracy.');
    }

    public function note(Request $r, LegalOrder $order)
    {
        $this->writable($r, $order);
        $data = $r->validate(['note' => 'required|string|max:10000']);
        OrderEvent::record($order, 'note', $data['note'], $r->user()->id);

        return back()->with('success', 'Dodano notatkę.');
    }

    public function proceeding(Request $r, LegalOrder $order)
    {
        $this->writable($r, $order);
        $this->manageable($r, $order);
        $data = $r->validate(['court' => 'required|string|max:255', 'signature' => 'required|string|max:255', 'type' => 'nullable|string|max:255',
            'krz_reference' => 'nullable|string|max:255', 'participants' => 'nullable|string|max:10000', 'notes' => 'nullable|string|max:10000']);
        DB::transaction(function () use ($order, $data, $r) {
            $order->proceedings()->create($data);
            OrderEvent::record($order, 'proceeding', 'Dodano postępowanie: '.$data['signature'], $r->user()->id);
        });

        return back()->with('success', 'Dodano postępowanie.');
    }

    public function upload(Request $r, LegalOrder $order)
    {
        $this->writable($r, $order);
        $data = $r->validate(['file' => 'required|file|max:25600|mimes:pdf,doc,docx,xls,xlsx,txt,csv,png,jpg,jpeg,eml',
            'stage' => 'required|in:source,draft,approved', 'version' => 'required|integer|min:1|max:100000']);
        $file = $r->file('file');
        $diskName = config('orders.document_disk', 'local');
        $path = $file->store('legal-orders/'.$order->id, $diskName);
        abort_unless($path, 500, 'Nie udało się zapisać pliku.');
        try {
            DB::transaction(function () use ($order, $r, $file, $path, $data, $diskName) {
                $order->documents()->create(['company_id' => $order->company_id, 'type' => 'upload', 'original_filename' => mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 240),
                    'stored_path' => $path, 'mime_type' => $file->getMimeType(), 'size' => $file->getSize(), 'uploaded_by' => $r->user()->id, 'storage_owner_id' => $r->user()->id, 'legal_stage' => $data['stage'], 'legal_version' => $data['version'], 'legal_disk' => $diskName]);
                OrderEvent::record($order, 'document', 'Dodano dokument: '.$file->getClientOriginalName().' (wersja '.$data['version'].').', $r->user()->id);
            });
        } catch (\Throwable $e) {
            Storage::disk($diskName)->delete($path);
            throw $e;
        }

        return back()->with('success', 'Dodano dokument.');
    }

    public function download(Request $r, LegalOrder $order, Document $document)
    {
        $this->access->authorize($r->user(), $order);
        abort_unless((int) $document->legal_order_id === $order->id, 404);
        abort_unless(Storage::disk($document->legal_disk ?: 'local')->exists($document->stored_path), 404);

        return Storage::disk($document->legal_disk ?: 'local')->download($document->stored_path, $document->original_filename, ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    public function report(Request $r, LegalOrder $order)
    {
        $this->access->authorize($r->user(), $order);
        $r->validate(['audience' => 'nullable|in:internal,client', 'format' => 'nullable|in:html,pdf']);
        if ($r->input('format') === 'pdf') {
            return Pdf::loadView('orders.report', $this->detail($r, $order) + ['clientReport' => $r->input('audience') === 'client'])->setPaper('a4')->download(str_replace('/', '-', $order->number()).'-raport.pdf');
        }

        return response()->view('orders.report', $this->detail($r, $order) + ['clientReport' => $r->input('audience') === 'client'])->header('Cache-Control', 'private, no-store');
    }

    public function mine(Request $r)
    {
        $this->permission($r);
        $tasks = OrderTask::whereHas('order', fn ($q) => $q->visibleTo($r->user()))->where('assigned_to', $r->user()->id)
            ->with(['order.company', 'assignee'])->orderByRaw("CASE WHEN status IN ('completed','cancelled') THEN 1 ELSE 0 END")->orderBy('due_date')->get();

        return view('orders.mine', compact('tasks'));
    }

    public function dashboard(Request $r)
    {
        $this->permission($r);
        $q = LegalOrder::visibleTo($r->user());
        $counts = ['Nowe' => (clone $q)->whereIn('status', ['new', 'assessment'])->count(), 'W realizacji' => (clone $q)->where('status', 'active')->count(),
            'Po terminie' => (clone $q)->whereNotIn('status', ['completed', 'cancelled'])->whereDate('due_date', '<', today())->count(),
            'Zakończone' => (clone $q)->where('status', 'completed')->count()];
        $orders = (clone $q)->with(['company', 'owner'])->whereNotIn('status', ['completed', 'cancelled'])->orderByRaw('due_date IS NULL')->orderBy('due_date')->limit(12)->get();

        return view('orders.dashboard', compact('counts', 'orders'));
    }

    public function clients(Request $r)
    {
        $this->permission($r);
        $companies = $this->companies($r)->orderBy('name')->get();

        return view('orders.clients', ['companies' => $companies, 'canManage' => $this->access->allowed($r->user(), 'orders.manage')]);
    }

    public function clientShow(Request $r, Company $company)
    {
        $this->permission($r);
        abort_unless($this->companies($r)->whereKey($company->id)->exists(), 404);
        $canManageRules = $this->access->manageMailRules($r->user());
        $rules = $canManageRules ? OrderSenderRule::where('company_id', $company->id)->whereHas('mailbox')
            ->with(['mailbox:id,email,enabled', 'company:id,name', 'owner:id,name'])->orderBy('sender_email')->get() : collect();

        return view('orders.client-show', compact('company', 'rules', 'canManageRules'));
    }

    public function clientStore(Request $r)
    {
        $this->permission($r, 'orders.manage');
        $data = $r->validate(['name' => 'required|string|max:255', 'email' => 'nullable|email|max:255', 'phone' => 'nullable|string|max:30', 'address' => 'nullable|string|max:255', 'notes' => 'nullable|string|max:10000']);
        Company::create($data + ['company_type' => 'client', 'status' => 'active', 'is_owner' => false, 'show_in_dashboard' => false]);

        return back()->with('success', 'Dodano klienta.');
    }
}
