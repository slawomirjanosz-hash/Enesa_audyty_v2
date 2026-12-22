<?php

namespace App\Console\Commands;

use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderAiSetting;
use App\Modules\Orders\Models\OrderMailbox;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class OrderResetWorkspace extends Command
{
    protected $signature = 'orders:reset-workspace {--confirm= : Dokładna domena tej instalacji; bez niej tylko podgląd}';

    protected $description = 'Czyści aktywne zlecenia tej instalacji po wykonaniu prywatnej zaszyfrowanej kopii';

    public function handle(): int
    {
        $ids = LegalOrder::pluck('id')->all();
        if (! $this->option('confirm')) {
            $this->line(json_encode(['active_orders' => count($ids), 'dry_run' => true]));

            return self::SUCCESS;
        }
        abort_unless(config('orders.profile') === 'law' && $this->option('confirm') === parse_url(config('app.url'), PHP_URL_HOST), 422, 'Potwierdzenie musi odpowiadać domenie tej instalacji kancelarii.');
        $tasks = DB::table('legal_order_tasks')->whereIn('legal_order_id', $ids)->pluck('id');
        $snapshot = ['created_at' => now()->toIso8601String(), 'installation' => parse_url(config('app.url'), PHP_URL_HOST), 'tables' => []];
        foreach (['legal_orders', 'legal_order_user', 'legal_order_tasks', 'legal_order_times', 'legal_order_events', 'legal_order_proceedings', 'legal_order_messages', 'legal_order_surveys', 'legal_case_drafts', 'documents'] as $table) {
            $snapshot['tables'][$table] = DB::table($table)->whereIn($table === 'legal_orders' ? 'id' : 'legal_order_id', $ids)->get()->toArray();
        }
        $snapshot['tables']['legal_task_drafts'] = DB::table('legal_task_drafts')->whereIn('legal_order_task_id', $tasks)->get()->toArray();
        $snapshot['mailbox_state'] = OrderMailbox::get(['id', 'enabled', 'import_from', 'import_until'])->toArray();
        $disk = config('orders.document_disk', 'local');
        $path = 'legal-orders-backups/'.now()->format('Ymd-His').'-'.Str::uuid().'.json.enc';
        abort_unless(Storage::disk($disk)->put($path, Crypt::encryptString(json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))), 500, 'Kopia nie została zapisana. Nie usunięto zleceń.');
        DB::transaction(function () use ($ids) {
            OrderMailbox::query()->update(['enabled' => false, 'import_from' => null, 'import_until' => null]);
            OrderAiSetting::current()->fill(['enabled' => false])->save();
            // Wyłącznie reset pozwala ponownie pobrać te same maile w nowym, wskazanym zakresie.
            DB::table('legal_order_messages')->whereIn('legal_order_id', $ids)->update(['mailbox_id' => null]);
            LegalOrder::whereIn('id', $ids)->delete();
        });
        $this->line(json_encode(['removed_orders' => count($ids), 'active_orders_remaining' => LegalOrder::count(), 'backup_disk' => $disk, 'backup_path' => $path, 'mail_paused' => true]));

        return self::SUCCESS;
    }
}
