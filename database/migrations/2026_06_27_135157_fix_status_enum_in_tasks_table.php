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
            DB::statement('ALTER TABLE tasks DROP CONSTRAINT IF EXISTS tasks_status_check');
            DB::statement("ALTER TABLE tasks ADD CONSTRAINT tasks_status_check CHECK (status IN ('pending','todo','in_progress','done'))");
            DB::statement("ALTER TABLE tasks ALTER COLUMN status SET DEFAULT 'todo'");
        }

        DB::statement("UPDATE tasks SET status = 'todo' WHERE status = 'pending'");
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE tasks MODIFY COLUMN status ENUM('todo','in_progress','done') NOT NULL DEFAULT 'todo'");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE tasks DROP CONSTRAINT IF EXISTS tasks_status_check');
            DB::statement("ALTER TABLE tasks ADD CONSTRAINT tasks_status_check CHECK (status IN ('pending','todo','in_progress','done'))");
            DB::statement("ALTER TABLE tasks ALTER COLUMN status SET DEFAULT 'pending'");
        }

        DB::statement("UPDATE tasks SET status = 'pending' WHERE status = 'todo'");
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE tasks MODIFY COLUMN status ENUM('pending','in_progress','done') NOT NULL DEFAULT 'pending'");
        }
    }
};
