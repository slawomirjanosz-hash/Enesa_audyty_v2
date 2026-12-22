<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_task_drafts', fn (Blueprint $t) => $t->unsignedBigInteger('generated_document_id')->nullable());
        Schema::table('legal_case_drafts', fn (Blueprint $t) => $t->unsignedBigInteger('generated_document_id')->nullable());
        Schema::create('order_message_document_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_message_id')->constrained('legal_order_messages')->cascadeOnDelete();
            $t->foreignId('generated_document_version_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('requested_by');
            $t->unique(['order_message_id', 'generated_document_version_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_message_document_versions');
        Schema::table('legal_task_drafts', fn (Blueprint $t) => $t->dropColumn('generated_document_id'));
        Schema::table('legal_case_drafts', fn (Blueprint $t) => $t->dropColumn('generated_document_id'));
    }
};
