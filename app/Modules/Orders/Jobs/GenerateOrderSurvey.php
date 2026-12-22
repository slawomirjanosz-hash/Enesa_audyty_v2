<?php

namespace App\Modules\Orders\Jobs;

use App\Models\CompanySettings;
use App\Models\User;
use App\Modules\Orders\Models\OrderSurvey;
use App\Modules\Orders\Services\OrderAccess;
use App\Modules\Orders\Services\OrderSurveyGenerator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class GenerateOrderSurvey implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public bool $failOnTimeout = true;

    public function __construct(public int $surveyId)
    {
        $this->onQueue('orders');
    }

    private function allowed(OrderSurvey $survey): bool
    {
        $actor = User::find($survey->created_by);

        return $survey->order && CompanySettings::moduleIsEnabled('orders') && $survey->task && $actor?->is_active
            && app(OrderAccess::class)->manage($actor, $survey->order)
            && $survey->task->legal_order_id === $survey->legal_order_id && ! in_array($survey->task->status, ['completed', 'cancelled'], true)
            && ! in_array($survey->order->status, ['completed', 'cancelled'], true);
    }

    public function handle(OrderSurveyGenerator $generator): void
    {
        $survey = OrderSurvey::find($this->surveyId);
        if (! $survey || $survey->status !== 'queued') {
            return;
        }
        if (! $this->allowed($survey)) {
            $this->failed(null);

            return;
        }
        if (! OrderSurvey::whereKey($survey->id)->where('status', 'queued')->update(['status' => 'generating'])) {
            return;
        }
        try {
            $data = $generator->generate($survey);
            DB::transaction(function () use ($data) {
                $current = OrderSurvey::whereKey($this->surveyId)->lockForUpdate()->firstOrFail();
                if ($current->status === 'generating' && $this->allowed($current)) {
                    $current->update($data + ['status' => 'draft']);
                } else {
                    $this->failed(null);
                }
            });
        } catch (\Throwable) {
            $this->failed(null);
        }
    }

    public function failed(?\Throwable $exception): void
    {
        OrderSurvey::whereKey($this->surveyId)->whereIn('status', ['queued', 'generating'])->update(['status' => 'failed']);
    }
}
