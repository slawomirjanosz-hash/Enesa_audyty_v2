<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_orders', function (Blueprint $t) {
            $t->id();
            $t->uuid('reference')->unique();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->string('title');
            $t->text('description')->nullable();
            $t->string('status')->default('new');
            $t->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->date('due_date')->nullable();
            $t->unsignedInteger('estimated_minutes')->nullable();
            $t->unsignedBigInteger('hourly_rate_cents')->default(0);
            $t->unsignedBigInteger('fixed_amount_cents')->nullable();
            $t->text('assessment')->nullable();
            $t->text('summary')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'due_date']);
        });
        Schema::create('legal_order_user', function (Blueprint $t) {
            $t->id();
            $t->foreignId('legal_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->unique(['legal_order_id', 'user_id']);
        });
        Schema::create('legal_order_tasks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('legal_order_id')->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->text('description')->nullable();
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status')->default('proposed');
            $t->date('due_date')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->text('result')->nullable();
            $t->string('source_key')->nullable()->unique();
            $t->timestamps();
        });
        Schema::create('legal_order_times', function (Blueprint $t) {
            $t->id();
            $t->foreignId('legal_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('legal_order_task_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->date('work_date');
            $t->unsignedInteger('minutes');
            $t->unsignedBigInteger('hourly_rate_cents')->default(0);
            $t->text('description');
            $t->timestamps();
        });
        Schema::create('legal_order_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('legal_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind');
            $t->text('description');
            $t->timestamps();
        });
        Schema::create('legal_order_proceedings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('legal_order_id')->constrained()->cascadeOnDelete();
            $t->string('court');
            $t->string('signature');
            $t->string('type')->nullable();
            $t->string('krz_reference')->nullable();
            $t->text('participants')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::table('documents', function (Blueprint $t) {
            $t->foreignId('legal_order_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('legal_stage')->nullable();
            $t->unsignedInteger('legal_version')->nullable();
        });
        Schema::create('legal_mailboxes', function (Blueprint $t) {
            $t->id();
            $t->string('email')->unique();
            $t->string('imap_host');
            $t->unsignedInteger('imap_port')->default(993);
            $t->string('imap_encryption')->default('ssl');
            $t->string('smtp_host');
            $t->unsignedInteger('smtp_port')->default(587);
            $t->string('smtp_encryption')->default('tls');
            $t->text('username');
            $t->text('password');
            $t->boolean('enabled')->default(false);
            $t->boolean('sender_filter_enabled')->default(true);
            $t->timestamp('synced_at')->nullable();
            $t->string('sync_status')->nullable();
            $t->string('imap_test_status')->nullable();
            $t->string('smtp_test_status')->nullable();
            $t->timestamps();
        });
        Schema::create('legal_sender_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('mailbox_id')->constrained('legal_mailboxes')->cascadeOnDelete();
            $t->string('sender_email');
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $t->unsignedBigInteger('hourly_rate_cents')->default(0);
            $t->boolean('enabled')->default(true);
            $t->unique(['mailbox_id', 'sender_email']);
            $t->timestamps();
        });
        Schema::create('legal_order_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('legal_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('mailbox_id')->nullable()->constrained('legal_mailboxes')->restrictOnDelete();
            $t->string('source_key');
            $t->string('message_id')->nullable();
            $t->text('references')->nullable();
            $t->string('sender');
            $t->string('recipient');
            $t->string('subject');
            $t->longText('body');
            $t->longText('raw_headers')->nullable();
            $t->string('direction')->default('incoming');
            $t->string('status')->default('received');
            $t->timestamp('received_at')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->string('analysis_status')->default('pending');
            $t->text('analysis_summary')->nullable();
            $t->timestamps();
            $t->unique(['mailbox_id', 'source_key']);
            $t->index('message_id');
        });
        Schema::create('legal_ai_settings', function (Blueprint $t) {
            $t->id();
            $t->string('provider')->default('anthropic');
            $t->string('model')->nullable();
            $t->text('api_key')->nullable();
            $t->boolean('enabled')->default(false);
            $t->timestamps();
        });
        foreach (['orders.view', 'orders.create', 'orders.manage', 'orders.team.view', 'orders.billing', 'orders.settings'] as $name) {
            Permission::findOrCreate($name, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_ai_settings');
        Schema::dropIfExists('legal_order_messages');
        Schema::dropIfExists('legal_sender_rules');
        Schema::dropIfExists('legal_mailboxes');
        Schema::table('documents', function (Blueprint $t) {
            $t->dropConstrainedForeignId('legal_order_id');
            $t->dropColumn(['legal_stage', 'legal_version']);
        });
        foreach (['legal_order_proceedings', 'legal_order_events', 'legal_order_times', 'legal_order_tasks', 'legal_order_user', 'legal_orders'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
