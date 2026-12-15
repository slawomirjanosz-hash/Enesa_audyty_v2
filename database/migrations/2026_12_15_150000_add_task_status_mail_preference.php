<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['tasks', 'board_tasks'] as $table) {
            Schema::table($table, fn (Blueprint $table) => $table->boolean('notify_creator_on_status_change')->default(false));
        }
    }

    public function down(): void
    {
        foreach (['tasks', 'board_tasks'] as $table) {
            Schema::table($table, fn (Blueprint $table) => $table->dropColumn('notify_creator_on_status_change'));
        }
    }
};
