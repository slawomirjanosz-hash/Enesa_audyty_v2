<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_orders', fn (Blueprint $t) => $t->softDeletes());
        Schema::table('legal_mailboxes', function (Blueprint $t) {
            $t->date('import_from')->nullable();
            $t->date('import_until')->nullable();
        });
        Schema::create('legal_case_drafts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('legal_order_id')->unique()->constrained()->restrictOnDelete();
            $t->foreignId('source_message_id')->nullable()->constrained('legal_order_messages')->nullOnDelete();
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $t->string('status')->default('queued');
            $t->uuid('request_token');
            $t->unsignedInteger('version')->default(0);
            $t->string('title')->nullable();
            $t->text('summary')->nullable();
            $t->longText('content')->nullable();
            $t->json('missing_fields')->nullable();
            $t->json('recommended_actions')->nullable();
            $t->string('email_subject')->nullable();
            $t->text('email_body')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_case_drafts');
        Schema::table('legal_mailboxes', fn (Blueprint $t) => $t->dropColumn(['import_from', 'import_until']));
        Schema::table('legal_orders', fn (Blueprint $t) => $t->dropSoftDeletes());
    }
};
