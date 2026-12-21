<?php

namespace App\Modules\Orders\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class OrderTask extends Model
{
    use SoftDeletes;

    protected $table = 'legal_order_tasks';

    protected $guarded = ['id'];

    public const STATUSES = ['proposed' => 'Do zatwierdzenia', 'todo' => 'Do wykonania', 'in_progress' => 'W toku', 'waiting' => 'Oczekujące', 'completed' => 'Wykonane', 'cancelled' => 'Anulowane'];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'started_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function draft(): HasOne
    {
        return $this->hasOne(OrderTaskDraft::class, 'legal_order_task_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(LegalOrder::class, 'legal_order_id');
    }

    public function surveys(): HasMany
    {
        return $this->hasMany(OrderSurvey::class, 'legal_order_task_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to')->withTrashed();
    }
}
