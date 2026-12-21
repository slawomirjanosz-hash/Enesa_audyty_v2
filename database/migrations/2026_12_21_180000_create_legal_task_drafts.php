<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_task_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legal_order_task_id')->unique()->constrained('legal_order_tasks')->cascadeOnDelete();
            $table->foreignId('source_message_id')->nullable()->constrained('legal_order_messages')->nullOnDelete();
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('request_token');
            $table->string('status', 20)->default('queued');
            $table->unsignedInteger('version')->default(0);
            $table->string('title')->nullable();
            $table->text('summary')->nullable();
            $table->longText('content')->nullable();
            $table->json('missing_fields')->nullable();
            $table->string('email_subject')->nullable();
            $table->text('email_body')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_task_drafts');
    }
};
