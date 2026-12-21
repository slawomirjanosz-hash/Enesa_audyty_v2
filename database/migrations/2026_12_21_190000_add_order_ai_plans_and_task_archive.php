<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_order_messages', fn (Blueprint $t) => $t->json('analysis_plan')->nullable());
        Schema::table('legal_task_drafts', fn (Blueprint $t) => $t->json('recommended_actions')->nullable());
        Schema::table('legal_order_tasks', fn (Blueprint $t) => $t->softDeletes());
    }

    public function down(): void
    {
        Schema::table('legal_order_messages', fn (Blueprint $t) => $t->dropColumn('analysis_plan'));
        Schema::table('legal_task_drafts', fn (Blueprint $t) => $t->dropColumn('recommended_actions'));
        Schema::table('legal_order_tasks', fn (Blueprint $t) => $t->dropSoftDeletes());
    }
};
