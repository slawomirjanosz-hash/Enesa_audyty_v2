<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('internal_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('first_user_id')->constrained('users');
            $table->foreignId('second_user_id')->constrained('users');
            // Explicit allowlisted context, never a caller-controlled morph class.
            $table->string('context_kind', 10)->default('direct');
            $table->unsignedBigInteger('context_id')->default(0);
            $table->timestamps();
            $table->unique(['first_user_id', 'second_user_id', 'context_kind', 'context_id'], 'internal_chat_pair_context');
            $table->index(['second_user_id', 'updated_at']);
        });
        Schema::create('internal_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('internal_conversations')->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users');
            $table->uuid('client_id');
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->string('mail_status', 15)->default('off');
            $table->timestamps();
            $table->unique(['sender_id', 'client_id']);
            $table->index(['conversation_id', 'id']);
            $table->index(['conversation_id', 'read_at', 'sender_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('internal_messages');
        Schema::dropIfExists('internal_conversations');
    }
};
