<?php

namespace App\Modules\Orders\Http;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Jobs\AnalyzeOrderMessage;
use App\Modules\Orders\Jobs\SendOrderReply;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderEvent;
use App\Modules\Orders\Models\OrderMessage;
use App\Modules\Orders\Services\OrderAccess;
use App\Modules\Orders\Services\OrderDocumentAttachments;
use App\Modules\Orders\Services\OrderReplyComposer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderMailController extends Controller
{
    public function __construct(private OrderAccess $access) {}

    private function check(Request $r, LegalOrder $order, ?OrderMessage $message = null): void
    {
        $this->access->authorize($r->user(), $order);
        if ($message) {
            abort_unless($message->legal_order_id === $order->id, 404);
        }
        abort_unless($this->access->manage($r->user(), $order), 403);
        abort_if(in_array($order->status, ['completed', 'cancelled'], true), 422, 'Najpierw otwórz ponownie zlecenie.');
    }

    public function store(Request $r, LegalOrder $order)
    {
        $this->check($r, $order);
        $data = $r->validate(['sender' => 'required|email|max:255', 'recipient' => 'required|email|max:255', 'subject' => 'required|string|max:255', 'body' => 'required|string|max:100000',
            'received_at' => 'required|date', 'message_id' => 'nullable|string|max:255']);
        $data['source_key'] = hash('sha256', ($data['message_id'] ?? '').$data['sender'].$data['body']);
        if ($order->messages()->whereNull('mailbox_id')->where('source_key', $data['source_key'])->exists()) {
            return back()->with('success', 'Ta wiadomość jest już zapisana.');
        }
        DB::transaction(function () use ($order, $data, $r) {
            $message = $order->messages()->create($data + ['analysis_status' => 'manual']);
            OrderEvent::record($order, 'message', 'Ręcznie dołączono wiadomość: '.$message->subject, $r->user()->id);
        });

        return back()->with('success', 'Zapisano wiadomość. Wysyłka odpowiedzi wymaga wiadomości odebranej z podłączonej skrzynki.');
    }

    public function analyze(Request $r, LegalOrder $order, OrderMessage $message)
    {
        $this->check($r, $order, $message);
        abort_unless($message->direction === 'incoming', 422);
        $message->update(['analysis_status' => 'pending', 'analysis_plan' => null]);
        AnalyzeOrderMessage::dispatch($message->id);

        return back()->with('success', 'Zlecono analizę wiadomości.');
    }

    public function analysisStatus(Request $r, LegalOrder $order, OrderMessage $message)
    {
        $this->access->authorize($r->user(), $order);
        abort_unless($message->legal_order_id === $order->id, 404);

        return response()->json(['status' => $message->analysis_status, 'html' => view('orders.analysis', [
            'message' => $message, 'order' => $order, 'closed' => in_array($order->status, ['completed', 'cancelled'], true),
            'canManage' => $this->access->manage($r->user(), $order),
        ])->render()])->header('Cache-Control', 'private, no-store');
    }

    public function move(Request $r, LegalOrder $order, OrderMessage $message)
    {
        $this->check($r, $order, $message);
        $data = $r->validate(['target_id' => 'required|integer']);
        $target = LegalOrder::findOrFail($data['target_id']);
        $this->check($r, $target);
        abort_unless($message->direction === 'incoming', 422);
        DB::transaction(function () use ($message, $target, $order, $r) {
            $message->update(['legal_order_id' => $target->id]);
            OrderEvent::record($order, 'message_moved', 'Przeniesiono wiadomość #'.$message->id.' do '.$target->number(), $r->user()->id);
            OrderEvent::record($target, 'message_moved', 'Dołączono wiadomość #'.$message->id.' z '.$order->number(), $r->user()->id);
        });

        return back()->with('success', 'Przypisano wiadomość do wskazanego zlecenia. Dotychczasowe zadania i dokumenty pozostają w źródłowym zleceniu.');
    }

    public function reply(Request $r, LegalOrder $order, OrderMessage $message)
    {
        $this->check($r, $order, $message);
        abort_unless($message->direction === 'incoming' && $message->mailbox, 422, 'Wybierz wiadomość odebraną z podłączonej skrzynki.');
        $data = $r->validate(['subject' => ['required', 'string', 'max:255', 'not_regex:/[\r\n]/'], 'body' => 'required|string|max:50000', 'send_token' => 'required|uuid']);
        $prepared = $r->validate(['reply_draft_revision' => ['nullable', 'regex:/^[a-f0-9]{64}$/'], 'reply_source_id' => 'required_with:reply_draft_revision|integer']);
        $revision = $prepared['reply_draft_revision'] ?? null;
        if ($revision !== null && (int) $prepared['reply_source_id'] !== $message->id) {
            throw ValidationException::withMessages(['body' => 'Wybierz szkic powiązany z właściwą wiadomością.']);
        }
        $attachments = $r->validate(['document_versions' => 'sometimes|array|max:5', 'document_versions.*' => 'required|integer|distinct']);
        $reply = DB::transaction(function () use ($message, $order, $data, $r, $attachments, $revision) {
            LegalOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $composer = app(OrderReplyComposer::class);
            $key = $revision !== null ? $composer->sourceKey($message, $revision) : 'reply:'.$data['send_token'];
            if ($existing = OrderMessage::where('mailbox_id', $message->mailbox_id)->where('source_key', $key)->first()) {
                abort_unless($existing->legal_order_id === $order->id, 404);

                return $existing;
            }
            if ($revision !== null) {
                $draft = $composer->forOrder($order);
                if (! $draft || $draft['source']->id !== $message->id || ! hash_equals($draft['revision'], $revision)) {
                    throw ValidationException::withMessages(['body' => 'Korespondencja lub szkic uległy zmianie. Sprawdź aktualną wiadomość i przygotowaną odpowiedź przed wysłaniem.']);
                }
                if ($reason = $composer->blockedReason($r->user(), $order, $draft)) {
                    throw ValidationException::withMessages(['body' => $reason]);
                }
            }
            $versions = app(OrderDocumentAttachments::class)->validate($order, $attachments['document_versions'] ?? [], $r->user());
            $reply = $order->messages()->create(['mailbox_id' => $message->mailbox_id, 'source_key' => $key, 'message_id' => Str::uuid().'@'.Str::after($message->mailbox->email, '@'),
                'references' => trim(($message->references ?? '').' '.($message->message_id ? '<'.$message->message_id.'>' : '')),
                'sender' => $message->mailbox->email, 'recipient' => $message->sender, 'subject' => $data['subject'], 'body' => $data['body'], 'direction' => 'outgoing', 'status' => 'queued', 'analysis_status' => 'none']);
            foreach ($versions as $version) {
                $reply->documentVersions()->attach($version->id, ['requested_by' => $r->user()->id]);
            }
            OrderEvent::record($order, 'reply_queued', 'Zatwierdzono odpowiedź do '.$reply->recipient.' ze skrzynki '.$reply->sender.'. Załączniki PDF: '.count($versions).'.', $r->user()->id);
            SendOrderReply::dispatch($reply->id)->afterCommit();

            return $reply;
        });

        return redirect(route('orders.show', [$order, 'tab' => 'messages']).'#message-'.$reply->id)->with('success', $reply->status === 'failed' ? 'Poprzednia wysyłka nie została potwierdzona. Sprawdź folder Wysłane przed ponowieniem.' : 'Odpowiedź jest zapisana w Korespondencji. Jej stan wysyłki jest widoczny przy wiadomości.');
    }
}
