<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE project_requirements DROP CONSTRAINT IF EXISTS project_requirements_status_check');
            DB::statement("ALTER TABLE project_requirements ADD CONSTRAINT project_requirements_status_check CHECK (status IN ('planned', 'requested', 'ordered', 'in_progress', 'purchased', 'completed', 'cancelled'))");

            return;
        }

        Schema::table('project_requirements', function (Blueprint $table) {
            $table->enum('status', ['planned', 'requested', 'ordered', 'in_progress', 'purchased', 'completed', 'cancelled'])
                ->default('requested')->change();
        });
    }

    public function down(): void
    {
        DB::table('project_requirements')->where('status', 'completed')->update(['status' => 'purchased']);
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE project_requirements DROP CONSTRAINT IF EXISTS project_requirements_status_check');
            DB::statement("ALTER TABLE project_requirements ADD CONSTRAINT project_requirements_status_check CHECK (status IN ('planned', 'requested', 'ordered', 'in_progress', 'purchased', 'cancelled'))");

            return;
        }

        Schema::table('project_requirements', function (Blueprint $table) {
            $table->enum('status', ['planned', 'requested', 'ordered', 'in_progress', 'purchased', 'cancelled'])
                ->default('requested')->change();
        });
    }
};
