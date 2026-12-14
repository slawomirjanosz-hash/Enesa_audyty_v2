<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('job_title', 150)->nullable();
        });
        Schema::table('offers', function (Blueprint $table) {
            $table->boolean('show_job_title')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('offers', fn (Blueprint $table) => $table->dropColumn('show_job_title'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('job_title'));
    }
};
