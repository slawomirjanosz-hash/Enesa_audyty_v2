<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_order_surveys', function (Blueprint $t) {
            $t->id();
            $t->foreignId('legal_order_id')->constrained()->restrictOnDelete();
            $t->foreignId('legal_order_task_id')->constrained()->restrictOnDelete();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->string('status')->default('draft');
            $t->string('title');
            $t->text('intro')->nullable();
            $t->text('instructions');
            $t->json('questions')->nullable();
            $t->text('public_token')->nullable();
            $t->string('token_hash', 64)->nullable()->unique();
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->string('respondent_name')->nullable();
            $t->json('answers')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_order_surveys');
    }
};
