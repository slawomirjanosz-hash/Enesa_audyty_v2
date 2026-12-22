<?php

namespace App\Modules\Orders\Models;

use App\Models\Company;
use App\Models\Document;
use App\Models\User;
use App\Modules\Orders\Services\OrderAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class LegalOrder extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    public const STATUSES = ['new' => 'Nowe', 'assessment' => 'W ocenie', 'active' => 'W realizacji', 'waiting' => 'Oczekujące', 'completed' => 'Zakończone', 'cancelled' => 'Anulowane'];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'completed_at' => 'datetime', 'hourly_rate_cents' => 'integer', 'fixed_amount_cents' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $order) {
            $order->reference ??= (string) Str::uuid();
        });
    }

    public function caseDraft(): HasOne
    {
        return $this->hasOne(OrderCaseDraft::class, 'legal_order_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id')->withTrashed();
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'legal_order_user');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(OrderTask::class);
    }

    public function times(): HasMany
    {
        return $this->hasMany(OrderTime::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class);
    }

    public function proceedings(): HasMany
    {
        return $this->hasMany(OrderProceeding::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(OrderMessage::class);
    }

    public function number(): string
    {
        return 'ZL/'.($this->created_at?->format('Y') ?? now()->format('Y')).'/'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if (app(OrderAccess::class)->team($user)) {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('owner_id', $user->id)->orWhereHas('members', fn ($m) => $m->where('users.id', $user->id)));
    }

    public function recordedAmount(): int
    {
        return (int) $this->times->sum(fn ($time) => intdiv($time->minutes * $time->hourly_rate_cents + 30, 60));
    }
}
