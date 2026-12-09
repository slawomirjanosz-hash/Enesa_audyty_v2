<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedSmallInteger('annual_leave_days')->nullable();
            $table->unsignedSmallInteger('annual_leave_effective_year')->nullable();
        });
        Schema::table('hr_leave_entitlements', function (Blueprint $table) {
            $table->boolean('is_automatic')->default(false);
            $table->boolean('is_opening_balance')->default(false);
        });
        // Existing current/past pools were maintained as opening balances. Do not
        // retroactively add older carry to those already recorded snapshots.
        DB::table('hr_leave_entitlements')->where('year', '<=', now('Europe/Warsaw')->year)->update(['is_opening_balance' => true]);
    }

    public function down(): void
    {
        Schema::table('hr_leave_entitlements', fn (Blueprint $table) => $table->dropColumn(['is_automatic', 'is_opening_balance']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['annual_leave_days', 'annual_leave_effective_year']));
    }
};
