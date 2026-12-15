<?php

namespace App\Http\Controllers;

use App\Mail\InternalChatNotification;
use App\Models\InternalConversation;
use App\Models\InternalMessage;
use App\Models\User;
use App\Services\InternalChatAccess;
use App\Services\TaskReminderMailConfiguration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class InternalChatController extends Controller
{
    public function __construct(private InternalChatAccess $access) {}

    private function actor(Request $request): User
    {
        abort_unless($this->access->eligible($request->user()), 403);

        return $request->user();
    }

    private function conversation(Request $request, int $id): InternalConversation
    {
        $actor = $this->actor($request);
        $conversation = InternalConversation::findOrFail($id);
        abort_unless($this->access->visible($conversation, $actor), 404);

        return $conversation;
    }

    public function users(Request $request)
    {
        $actor = $this->actor($request);
        $data = $request->validate(['search' => 'nullable|string|max:100', 'page' => 'sometimes|integer|min:1', 'kind' => ['sometimes', Rule::in(['board', 'crm'])], 'task_id' => 'required_with:kind|integer|min:1']);
        if (isset($data['kind'])) {
            abort_unless($this->access->task($actor, $data['kind'], $data['task_id']), 404);
        }
        $users = $this->access->users()->whereKeyNot($actor->id)
            ->when($data['search'] ?? '', fn ($q, $search) => $q->where('name', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->orderBy('name')->orderBy('id')->get(['id', 'name', 'job_title'])
            ->filter(fn ($user) => ! isset($data['kind']) || $this->access->task($user, $data['kind'], $data['task_id']))->values();

        return response()->json(['users' => $users->slice(($request->integer('page', 1) - 1) * 30, 30)->values(), 'has_more' => $users->count() > $request->integer('page', 1) * 30]);
    }

    public function index(Request $request)
    {
        $actor = $this->actor($request);
        $request->validate(['page' => 'sometimes|integer|min:1']);
        $conversations = InternalConversation::where(fn ($q) => $q->where('first_user_id', $actor->id)->orWhere('second_user_id', $actor->id))
            ->withCount(['messages as unread' => fn ($q) => $q->where('sender_id', '!=', $actor->id)->whereNull('read_at')])
            ->orderByDesc('updated_at')->orderByDesc('id')->get()
            ->filter(fn ($c) => $this->access->visible($c, $actor))->values();
        $page = $conversations->slice(($request->integer('page', 1) - 1) * 30, 30);
        $users = User::withTrashed()->whereIn('id', $page->map(fn ($c) => $c->otherId($actor)))->get()->keyBy('id');

        return response()->json([
            'total_unread' => $conversations->sum('unread'),
            'has_more' => $conversations->count() > $request->integer('page', 1) * 30,
            'conversations' => $page->map(fn ($c) => [
                'id' => $c->id, 'name' => $users->get($c->otherId($actor))?->name ?? 'Usunięty użytkownik',
                'unread' => $c->unread, 'context' => $this->access->context($c, $actor),
            ])->values(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function start(Request $request)
    {
        $actor = $this->actor($request);
        $data = $request->validate([
            'recipient_id' => 'nullable|integer', 'kind' => ['required', Rule::in(['direct', 'board', 'crm'])],
            'task_id' => 'required_unless:kind,direct|integer|min:1',
        ]);
        $task = null;
        if ($data['kind'] !== 'direct') {
            $task = $this->access->task($actor, $data['kind'], $data['task_id']);
            abort_unless($task, 404);
        }
        $recipientId = $data['recipient_id'] ?? $task?->created_by;
        abort_if(! $recipientId || (int) $recipientId === $actor->id, 422, 'Wybierz inną osobę do rozmowy.');
        $recipient = $this->access->users()->findOrFail($recipientId);
        abort_if($task && ! $this->access->task($recipient, $data['kind'], $task->id), 422, 'Ta osoba nie ma dostępu do zadania.');
        $conversation = InternalConversation::firstOrCreate([
            'first_user_id' => min($actor->id, $recipient->id), 'second_user_id' => max($actor->id, $recipient->id),
            'context_kind' => $data['kind'], 'context_id' => $task?->id ?? 0,
        ]);

        return response()->json(['id' => $conversation->id]);
    }

    public function show(Request $request, int $id)
    {
        $conversation = $this->conversation($request, $id);
        $data = $request->validate(['before' => 'sometimes|integer|min:1']);
        $messages = $conversation->messages()->when($data['before'] ?? null, fn ($q, $before) => $q->where('id', '<', $before))
            ->orderByDesc('id')->limit(51)->get();
        $recipient = User::find($conversation->otherId($request->user()));

        return response()->json([
            'id' => $conversation->id, 'name' => $recipient?->name ?? 'Usunięty użytkownik',
            'can_send' => $this->access->eligible($recipient) && ($conversation->context_kind === 'direct' || $this->access->task($recipient, $conversation->context_kind, (int) $conversation->context_id)),
            'context' => $this->access->context($conversation, $request->user()),
            'has_more' => $messages->count() > 50,
            'messages' => $messages->take(50)->reverse()->values()->map(fn ($m) => $this->messageData($m, $request->user())),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function messageData(InternalMessage $message, User $actor): array
    {
        return ['id' => $message->id, 'body' => $message->body, 'own' => (int) $message->sender_id === $actor->id,
            'time' => $message->created_at->timezone('Europe/Warsaw')->format('d.m.Y H:i'),
            'read_at' => $message->read_at?->timezone('Europe/Warsaw')->format('d.m.Y H:i'), 'mail_status' => $message->mail_status];
    }

    public function send(Request $request, int $id)
    {
        $conversation = $this->conversation($request, $id);
        $actor = $request->user();
        $data = $request->validate(['body' => 'required|string|max:5000', 'client_id' => 'required|uuid', 'notify_mail' => 'sometimes|boolean']);
        abort_if(trim($data['body']) === '', 422, 'Wpisz wiadomość.');
        $recipient = User::find($conversation->otherId($actor));
        abort_unless($this->access->eligible($recipient), 422, 'Odbiorca jest nieaktywny.');
        abort_if($conversation->context_kind !== 'direct' && ! $this->access->task($recipient, $conversation->context_kind, (int) $conversation->context_id), 403, 'Odbiorca nie ma już dostępu do zadania.');
        $notify = $data['notify_mail'] ?? ($conversation->context_kind !== 'direct');
        $message = DB::transaction(function () use ($conversation, $actor, $data, $notify) {
            // Serialize sends in this thread. The UUID also makes a retried request idempotent.
            InternalConversation::whereKey($conversation->id)->lockForUpdate()->firstOrFail();
            $existing = InternalMessage::where('sender_id', $actor->id)->where('client_id', $data['client_id'])->first();
            if ($existing) {
                abort_unless((int) $existing->conversation_id === $conversation->id && $existing->body === trim($data['body']), 409);

                return $existing;
            }
            $message = $conversation->messages()->create(['sender_id' => $actor->id, 'body' => trim($data['body']), 'client_id' => $data['client_id'], 'mail_status' => $notify ? 'pending' : 'off']);
            $conversation->touch();

            return $message;
        });
        if ($message->wasRecentlyCreated && $notify) {
            try {
                if (app(TaskReminderMailConfiguration::class)->problem()) {
                    throw new \RuntimeException('Chat mail transport unavailable');
                }
                Mail::to($recipient->email)->send(new InternalChatNotification($actor->name, $conversation->id, $conversation->context_kind !== 'direct'));
                $message->update(['mail_status' => 'sent']);
            } catch (\Throwable $e) {
                report($e);
                $message->update(['mail_status' => 'failed']);
            }
        }

        return response()->json(['message' => $this->messageData($message, $actor)]);
    }

    public function read(Request $request, int $id)
    {
        $conversation = $this->conversation($request, $id);
        $data = $request->validate(['through_id' => 'required|integer|min:1']);
        abort_unless($conversation->messages()->whereKey($data['through_id'])->exists(), 422);
        $conversation->messages()->where('id', '<=', $data['through_id'])->where('sender_id', '!=', $request->user()->id)
            ->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['saved' => true]);
    }
}
