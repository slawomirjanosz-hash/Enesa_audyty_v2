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
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
        $attachments = $r->validate(['document_versions' => 'sometimes|array|max:5', 'document_versions.*' => 'required|integer|distinct']);
        DB::transaction(function () use ($message, $order, $data, $r, $attachments) {
            LegalOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $key = 'reply:'.$data['send_token'];
            if (OrderMessage::where('mailbox_id', $message->mailbox_id)->where('source_key', $key)->exists()) {
                return;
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
        });

        return back()->with('success', 'Zlecono wysyłkę. Wynik będzie widoczny przy wiadomości.');
    }
}
