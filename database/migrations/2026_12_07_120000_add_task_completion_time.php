<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['tasks', 'board_tasks'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->dateTime('completed_at')->nullable();
                $table->index(['created_by', 'status', 'due_date'], $name.'_creator_report');
            });
        }
    }

    public function down(): void
    {
        foreach (['tasks', 'board_tasks'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->dropIndex($name.'_creator_report');
                $table->dropColumn('completed_at');
            });
        }
    }
};
