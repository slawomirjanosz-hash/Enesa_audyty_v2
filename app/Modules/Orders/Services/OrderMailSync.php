<?php

namespace App\Modules\Orders\Services;

use App\Modules\Orders\Jobs\SyncOrderMailbox;
use App\Modules\Orders\Models\OrderMailbox;
use Illuminate\Support\Facades\Cache;

class OrderMailSync
{
    private function key(int $id): string
    {
        return 'orders-mail-work:'.$id;
    }

    public function state(int $id): array
    {
        $state = Cache::get($this->key($id), ['status' => 'idle', 'updated_at' => null]);
        if (in_array($state['status'], ['queued', 'running'], true) && $state['updated_at'] < now()->subMinutes(10)->timestamp) {
            $state['status'] = 'unknown';
        }

        return $state;
    }

    public function mark(int $id, string $status): void
    {
        Cache::put($this->key($id), ['status' => $status, 'updated_at' => now()->timestamp], now()->addHour());
    }

    public function request(OrderMailbox $box, bool $once = false): bool
    {
        return Cache::lock('orders-mail-request:'.$box->id, 10)->block(3, function () use ($box, $once) {
            if (in_array($this->state($box->id)['status'], ['queued', 'running'], true)) {
                return false;
            }
            $this->mark($box->id, 'queued');
            try {
                SyncOrderMailbox::dispatch($box->id, $once);
            } catch (\Throwable $e) {
                $this->mark($box->id, 'failed');
                throw $e;
            }

            return true;
        });
    }
}
