<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE companies DROP CONSTRAINT IF EXISTS companies_status_check');
            DB::statement("ALTER TABLE companies ADD CONSTRAINT companies_status_check CHECK (status IN ('pending', 'active', 'inactive', 'archived'))");
            DB::statement("ALTER TABLE companies ALTER COLUMN status SET DEFAULT 'pending'");
        }

        Schema::table('companies', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable()->after('status');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE companies MODIFY status ENUM('pending', 'active', 'inactive', 'archived') NOT NULL DEFAULT 'pending'");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE companies DROP CONSTRAINT IF EXISTS companies_status_check');
            DB::statement("ALTER TABLE companies ADD CONSTRAINT companies_status_check CHECK (status IN ('pending', 'active', 'inactive'))");
            DB::statement("ALTER TABLE companies ALTER COLUMN status SET DEFAULT 'pending'");
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE companies MODIFY status ENUM('pending', 'active', 'inactive') NOT NULL DEFAULT 'pending'");
        }

        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('archived_at');
        });
    }
};
