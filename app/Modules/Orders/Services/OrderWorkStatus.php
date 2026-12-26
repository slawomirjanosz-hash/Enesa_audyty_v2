<?php

namespace App\Modules\Orders\Services;

use App\Models\User;
use App\Modules\DocumentEngine\Models\GeneratedDocumentVersion;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderCaseDraft;
use App\Modules\Orders\Models\OrderMailbox;
use App\Modules\Orders\Models\OrderMessage;
use App\Modules\Orders\Models\OrderTaskDraft;
use Illuminate\Database\Eloquent\Collection;

class OrderWorkStatus
{
    public function mailboxes(User $actor, ?LegalOrder $order = null): Collection
    {
        if (! app(OrderAccess::class)->allowed($actor, 'orders.settings')) {
            return new Collection;
        }

        return OrderMailbox::query()->when($order, fn ($q) => $q->whereHas('messages', fn ($m) => $m->where('legal_order_id', $order->id)))
            ->withCount(['senderRules as active_rules_count' => fn ($q) => $q->where('enabled', true)])->get();
    }

    public function receiveState(User $actor, ?LegalOrder $order = null): array
    {
        $boxes = $this->mailboxes($actor, $order);
        $eligible = $boxes->filter(fn ($box) => $box->enabled && $box->import_from && $box->active_rules_count > 0);
        $states = $boxes->map(fn ($box) => app(OrderMailSync::class)->state($box->id));
        $busy = $states->contains(fn ($s) => in_array($s['status'], ['queued', 'running'], true));
        $latest = $states->sortByDesc('updated_at')->first();
        $reason = ! app(OrderAccess::class)->allowed($actor, 'orders.settings') ? 'Ręczny odbiór wymaga uprawnienia do ustawień poczty.'
            : (! config('orders.real_mail') ? 'Połączenia z pocztą są wyłączone.' : ($eligible->isEmpty() ? 'Brak aktywnej skrzynki z ustawionym zakresem i regułą nadawcy.' : null));
        $label = $busy ? ($states->contains('status', 'running') ? 'Odbieranie poczty…' : 'Odbiór czeka na rozpoczęcie…') : match ($latest['status'] ?? 'idle') {
            'ready' => 'Sprawdzono skrzynki. Lista wiadomości jest aktualizowana.',
            'failed' => 'Nie udało się odebrać poczty. Sprawdź ustawienia połączenia i ponów odbiór.',
            'unknown' => 'Brak potwierdzenia zakończenia odbioru. Możesz ponowić sprawdzenie.',
            default => 'Automatyczny odbiór co minutę. Możesz sprawdzić pocztę także teraz.',
        };
        // A failure in any checked mailbox must not be hidden by another successful mailbox.
        if (! $busy && $states->contains('status', 'failed')) {
            $label = 'Nie wszystkie skrzynki udało się sprawdzić. Zobacz wyniki w ustawieniach poczty.';
        }
        $status = $busy ? 'running' : ($states->contains('status', 'failed') ? 'failed' : ($states->contains('status', 'unknown') ? 'unknown' : ($latest['status'] ?? 'idle')));

        return ['status' => $status, 'busy' => $busy, 'allowed' => $reason === null, 'reason' => $reason, 'label' => $label,
            'revision' => hash('sha256', json_encode($states->all())), 'mailboxes' => $eligible];
    }

    public function activities(User $actor, ?LegalOrder $order = null): array
    {
        $ids = LegalOrder::visibleTo($actor)->when($order, fn ($q) => $q->whereKey($order->id))->select('legal_orders.id');
        $activities = [];
        $add = function (int $count, string $label) use (&$activities) {
            if ($count) {
                $activities[] = $label.($count > 1 ? ' ('.$count.')' : '');
            }
        };
        $add(OrderMessage::whereIn('legal_order_id', clone $ids)->where('direction', 'incoming')->where('analysis_status', 'pending')->count(), 'AI analizuje korespondencję i sprawdza dane');
        foreach (['queued' => 'Przygotowanie dokumentu czeka na rozpoczęcie', 'running' => 'AI przygotowuje treść dokumentu'] as $status => $label) {
            $count = OrderCaseDraft::whereIn('legal_order_id', clone $ids)->where('status', $status)->count()
                + OrderTaskDraft::whereHas('task', fn ($q) => $q->whereIn('legal_order_id', clone $ids))->where('status', $status)->count();
            $add($count, $label);
        }
        foreach (['queued' => 'Treść gotowa — pliki Word i PDF czekają na utworzenie', 'rendering' => 'Tworzenie plików Word i PDF'] as $status => $label) {
            $add(GeneratedDocumentVersion::whereHas('document', fn ($q) => $q->where('subject_type', 'legal-order')->whereIn('subject_id', clone $ids))
                ->where('status', $status)->count(), $label);
        }

        return $activities;
    }
}
