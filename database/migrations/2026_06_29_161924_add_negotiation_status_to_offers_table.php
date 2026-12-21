<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE offers DROP CONSTRAINT IF EXISTS offers_status_check');
            DB::statement("ALTER TABLE offers ADD CONSTRAINT offers_status_check CHECK (status IN ('w_toku', 'wygrana', 'przegrana', 'w_negocjacji', 'zarchiwizowana'))");
            DB::statement("ALTER TABLE offers ALTER COLUMN status SET DEFAULT 'w_toku'");
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE offers MODIFY status ENUM('w_toku', 'wygrana', 'przegrana', 'w_negocjacji', 'zarchiwizowana') NOT NULL DEFAULT 'w_toku'");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE offers DROP CONSTRAINT IF EXISTS offers_status_check');
            DB::statement("ALTER TABLE offers ADD CONSTRAINT offers_status_check CHECK (status IN ('w_toku', 'wygrana', 'przegrana', 'zarchiwizowana'))");
            DB::statement("ALTER TABLE offers ALTER COLUMN status SET DEFAULT 'w_toku'");
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE offers MODIFY status ENUM('w_toku', 'wygrana', 'przegrana', 'zarchiwizowana') NOT NULL DEFAULT 'w_toku'");
        }
    }
};
