<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_attendance_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('effective_from');
            $table->string('employment_fraction', 10)->default('full');
            $table->string('attendance_mode', 15)->default('manual');
            $table->time('start_time')->default('08:00');
            $table->timestamps();
            $table->unique(['user_id', 'effective_from']);
        });
        Schema::table('hr_attendances', function (Blueprint $table) {
            $table->string('source', 15)->default('manual');
            $table->boolean('excluded_from_auto')->default(false);
            $table->unsignedSmallInteger('scheduled_minutes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('hr_attendances', fn (Blueprint $table) => $table->dropColumn(['source', 'excluded_from_auto', 'scheduled_minutes']));
        Schema::dropIfExists('hr_attendance_schedules');
    }
};
