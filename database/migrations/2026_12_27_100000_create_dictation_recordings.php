<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dictation_recordings', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->nullable();
            $t->string('guest_key', 64)->nullable()->index();
            $t->foreign('user_id', 'dictation_user_fk')->references('id')->on('users')->cascadeOnDelete();
            $t->string('status', 20)->default('queued');
            $t->longText('audio')->nullable();
            $t->longText('transcript')->nullable();
            $t->string('error')->nullable();
            $t->timestamp('expires_at')->index();
            $t->timestamps();
            $t->index(['user_id', 'status'], 'dictation_user_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dictation_recordings');
    }
};
