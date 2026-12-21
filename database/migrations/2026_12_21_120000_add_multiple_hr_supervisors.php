<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_user_supervisors', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('supervisor_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['user_id', 'supervisor_id']);
            $table->index('supervisor_id');
        });
        Schema::create('hr_leave_observers', function (Blueprint $table) {
            $table->foreignId('hr_leave_id')->constrained('hr_leaves')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['hr_leave_id', 'user_id']);
            $table->index('user_id');
        });
        DB::table('users')->whereNotNull('supervisor_id')->orderBy('id')->chunkById(250, function ($users) {
            foreach ($users as $user) {
                DB::table('hr_user_supervisors')->insertOrIgnore(['user_id' => $user->id, 'supervisor_id' => $user->supervisor_id]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_leave_observers');
        Schema::dropIfExists('hr_user_supervisors');
    }
};
