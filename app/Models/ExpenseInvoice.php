<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ExpenseInvoice extends Model
{
    use SoftDeletes;

    public const WORKFLOW = ['new' => 'Nowa', 'read' => 'Odczytana', 'returned' => 'Do uzupełnienia', 'settled' => 'Rozliczona', 'disputed' => 'Rozbieżność', 'closed' => 'Zakończono'];

    public const SETTLEMENT_METHODS = ['refund' => 'Zwrot pracownikowi', 'advance' => 'Zwrot zaliczki', 'none' => 'Rozliczono'];

    public function isExcelImport(): bool
    {
        return str_contains($this->accounting_note ?? '', 'Import-ID: excel-costs-v1:');
    }

    public static function pendingWorkflowCount(User $user, bool $accounting): int
    {
        return static::query()->whereIn('workflow_status', $accounting ? ['new', 'disputed'] : ['settled', 'returned'])
            ->when(! $accounting, fn ($query) => $query->where('owner_id', $user->id))->count();
    }

    public function canBeDeletedBy(User $user, bool $accounting): bool
    {
        if ($this->settled_at || in_array($this->workflow_status, ['settled', 'closed'], true)) {
            return false;
        }

        if ($accounting) {
            return true;
        }

        if ($user->hasRole('admin')) {
            return $this->owner_id === $user->id || ($this->is_unassigned && $this->owner_id === null);
        }

        return
            (int) $this->created_by === $user->id
            && $this->owner_id === $user->id
            && ! $this->is_unassigned
            && ! $this->settled_at;
    }

    public function recordWorkflow(string $status, User $actor, ?string $note = null): void
    {
        $this->forceFill([
            'workflow_status' => $status,
            'workflow_history' => [...($this->workflow_history ?? []), [
                'status' => $status, 'actor' => $actor->name, 'actor_id' => $actor->id,
                'at' => now('Europe/Warsaw')->format('d.m.Y H:i'), 'note' => $note,
                'method' => $status === 'settled' ? $this->settlement_method : null,
                'amount' => $status === 'settled' ? $this->settlement_amount : null,
            ]],
        ]);
    }

    public const METHODS = ['unknown' => 'Nieustalona', 'card' => 'Karta', 'cash' => 'Gotówka', 'transfer' => 'Przelew'];

    public const SOURCES = ['unknown' => 'Nieustalone', 'company' => 'Firmowe', 'personal' => 'Prywatne'];

    public const PAYMENTS = ['unknown' => 'Nieustalone', 'unpaid' => 'Nieopłacona', 'paid' => 'Opłacona', 'partial' => 'Częściowo opłacona', 'settled' => 'Rozliczona — zamknięta'];

    protected $guarded = ['id'];

    protected $casts = ['purchase_date' => 'date', 'net_amount' => 'decimal:2', 'gross_amount' => 'decimal:2', 'is_unassigned' => 'boolean', 'settled_at' => 'datetime', 'revision' => 'integer', 'workflow_history' => 'array', 'settlement_amount' => 'decimal:2', 'simple_entry' => 'boolean'];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id')->withTrashed();
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ExpenseAttachment::class);
    }

    public const PAYMENT_LABEL_SQL = "CASE WHEN payment_status = 'unpaid' THEN 'Nieopłacono' WHEN payment_status = 'partial' THEN 'Częściowo opłacona' WHEN payment_source = 'personal' THEN 'Prywatnie' WHEN payment_source = 'company' THEN 'Służbowo' WHEN payment_status IN ('paid', 'settled') THEN 'Opłacona' ELSE 'Nie wiadomo' END";

    public function statusLabel(): string
    {
        return $this->settled_at ? 'Rozliczona' : ($this->is_unassigned ? 'Do przypisania' : 'Do rozliczenia');
    }
}
