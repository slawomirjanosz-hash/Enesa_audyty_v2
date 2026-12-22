<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\User;
use App\Modules\Orders\Models\OrderMailbox;
use App\Modules\Orders\Models\OrderMessage;
use App\Modules\Orders\Services\OrderInbox;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class InitializeLocalLawWorkspace extends Command
{
    protected $signature = 'orders:local-init';

    protected $description = 'Inicjalizuje wyłącznie izolowaną lokalną bazę kancelarii';

    public function handle(): int
    {
        if (! app()->environment('local') || config('database.default') !== 'sqlite' || basename(config('database.connections.sqlite.database')) !== 'law-local.sqlite' || config('orders.profile') !== 'law') {
            $this->error('Polecenie działa tylko w izolowanej lokalnej bazie law-local.sqlite.');

            return self::FAILURE;
        }
        $this->call('orders:configure');
        $access = [];
        foreach (['superadmin' => ['Superadministrator', 'superadmin@enesa.local'], 'lawyer' => ['Pracownik kancelarii', 'pracownik@enesa.local']] as $role => $identity) {
            $user = User::where('email', $identity[1])->first();
            if (! $user) {
                $password = Str::password(20, true, true, false);
                $user = User::create(['name' => $identity[0], 'email' => $identity[1], 'password' => $password, 'is_active' => true]);
                $user->forceFill(['email_verified_at' => now()])->save();
                $user->assignRole(Role::findOrCreate($role, 'web'));
                $access[] = $identity[0]."\nE-mail: ".$identity[1]."\nHasło: ".$password;
            }
        }
        if ($access) {
            Storage::disk('local')->append('law-local-access.txt', implode("\n\n", $access));
        }
        $owner = User::where('email', 'superadmin@enesa.local')->firstOrFail();
        $worker = User::where('email', 'pracownik@enesa.local')->firstOrFail();
        $client = Company::firstOrCreate(['email' => 'jan.kowalski@example.invalid'], ['name' => 'Jan Kowalski', 'company_type' => 'client', 'status' => 'active', 'is_owner' => false, 'show_in_dashboard' => false]);
        $box = OrderMailbox::firstOrCreate(['email' => 'kancelaria@example.invalid'], ['imap_host' => 'imap.example.invalid', 'imap_port' => 993, 'imap_encryption' => 'ssl', 'smtp_host' => 'smtp.example.invalid', 'smtp_port' => 587, 'smtp_encryption' => 'tls', 'username' => 'local-only', 'password' => Str::random(30), 'enabled' => false]);
        $box->update(['import_from' => today()->toDateString()]);
        $box->senderRules()->firstOrCreate(['sender_email' => $client->email], ['company_id' => $client->id, 'owner_id' => $owner->id, 'hourly_rate_cents' => 25000, 'enabled' => true]);
        $newMessage = ! OrderMessage::where('mailbox_id', $box->id)->where('source_key', 'local-contract-request')->exists();
        $message = app(OrderInbox::class)->ingest($box, ['source_key' => 'local-contract-request', 'message_id' => 'contract-request@example.invalid', 'sender' => $client->email,
            'subject' => 'Przygotowanie umowy', 'body' => 'Proszę o przygotowanie umowy obsługi prawnej do 31 grudnia 2026 r. Proszę również o podsumowanie zakresu i kosztów.', 'received_at' => now()]);
        $order = $message->order;
        if ($newMessage) {
            $order->members()->syncWithoutDetaching([$worker->id]);
        }
        $task = $order->tasks()->where('source_key', 'message:'.$message->id.':review')->first();
        if ($newMessage && $task && $task->status === 'proposed') {
            $task->update(['title' => 'Przygotuj projekt umowy obsługi prawnej', 'due_date' => '2026-12-31', 'assigned_to' => $worker->id]);
        }
        $this->info('Lokalna kancelaria: http://127.0.0.1:8010/login');
        $this->info('Dane pierwszego logowania: '.Storage::disk('local')->path('law-local-access.txt'));

        return self::SUCCESS;
    }
}
