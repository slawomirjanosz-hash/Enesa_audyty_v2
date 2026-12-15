<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('google_calendar_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->uuid('event_namespace');
            $table->text('access_token');
            $table->text('refresh_token');
            $table->timestamp('expires_at');
            $table->string('calendar_id', 1024)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->string('sync_error')->nullable();
            $table->timestamps();
        });
        Schema::create('google_calendar_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('google_calendar_connection_id')->constrained()->cascadeOnDelete();
            $table->string('source_type', 16);
            $table->unsignedBigInteger('source_id');
            $table->boolean('enabled')->default(true);
            $table->string('event_id')->nullable();
            $table->string('payload_hash', 64)->nullable();
            $table->timestamps();
            $table->unique(['google_calendar_connection_id', 'source_type', 'source_id'], 'google_calendar_source_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('google_calendar_items');
        Schema::dropIfExists('google_calendar_connections');
    }
};
