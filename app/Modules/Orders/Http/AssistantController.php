<?php

namespace App\Modules\Orders\Http;

use App\Http\Controllers\Controller;
use App\Modules\DocumentEngine\Models\GeneratedDocument;
use App\Modules\DocumentEngine\Models\GeneratedDocumentVersion;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderMessage;
use App\Modules\Orders\Models\OrderProceeding;
use App\Modules\Orders\Models\OrderTime;
use App\Modules\Orders\Services\OrderAccess;
use Illuminate\Http\Request;

class AssistantController extends Controller
{
    public function home(Request $request)
    {
        abort_unless(app(OrderAccess::class)->allowed($request->user()), 403);
        $ids = LegalOrder::visibleTo($request->user())->select('legal_orders.id');
        $documents = GeneratedDocument::where('subject_type', 'legal-order')->whereIn('subject_id', clone $ids);
        $review = GeneratedDocumentVersion::whereIn('generated_document_id', (clone $documents)->select('id'))
            ->where('status', 'ready')->whereNull('approved_at')
            ->whereRaw('number = (select max(v.number) from generated_document_versions v where v.generated_document_id = generated_document_versions.generated_document_id)')
            ->with('document')->latest('id')->limit(4)->get();
        $deadlines = LegalOrder::visibleTo($request->user())->whereNotIn('status', ['completed', 'cancelled'])->whereNotNull('due_date')
            ->with('company')->orderBy('due_date')->limit(4)->get();
        $counts = ['cases' => (clone $ids)->count(), 'mail' => OrderMessage::whereIn('legal_order_id', clone $ids)->where('direction', 'incoming')->count(),
            'documents' => $documents->count(), 'proceedings' => OrderProceeding::whereIn('legal_order_id', clone $ids)->count()];

        return view('orders.assistant-home', compact('review', 'deadlines', 'counts'));
    }

    public function area(Request $request, string $area)
    {
        abort_unless(app(OrderAccess::class)->allowed($request->user()), 403);
        abort_unless(in_array($area, ['mail', 'documents', 'proceedings', 'time'], true), 404);
        $ids = LegalOrder::visibleTo($request->user())->select('legal_orders.id');
        $titles = ['mail' => 'Poczta', 'documents' => 'Dokumenty', 'proceedings' => 'Postępowania', 'time' => 'Czas pracy'];
        $query = match ($area) {
            'mail' => OrderMessage::whereIn('legal_order_id', clone $ids)->latestPerOrder()
                ->with(['order' => fn ($q) => $q->with('company')->withCount('messages')])
                ->orderByRaw('COALESCE(received_at, sent_at, created_at) desc')->orderByDesc('id'),
            'documents' => GeneratedDocument::where('subject_type', 'legal-order')->whereIn('subject_id', clone $ids)->with('versions')->latest('id'),
            'proceedings' => OrderProceeding::whereIn('legal_order_id', clone $ids)->with('order.company')->latest('id'),
            'time' => OrderTime::whereIn('legal_order_id', clone $ids)->with('order.company', 'user')->orderByDesc('work_date')->orderByDesc('id'),
        };
        $items = $query->paginate(20);
        $cases = LegalOrder::visibleTo($request->user())->with('company')->latest('id')->limit(100)->get();

        return view('orders.assistant-area', ['area' => $area, 'title' => $titles[$area], 'items' => $items, 'cases' => $cases]);
    }
}
