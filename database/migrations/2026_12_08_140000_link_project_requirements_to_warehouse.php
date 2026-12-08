<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouse_items', function (Blueprint $table) {
            $table->string('name', 255)->change();
            $table->string('category', 120)->nullable()->change();
            $table->string('unit', 30)->change();
            $table->json('project_requirement_data')->nullable();
        });
        Schema::table('project_requirements', function (Blueprint $table) {
            $table->foreignId('warehouse_item_id')->nullable()->constrained()->nullOnDelete();
        });
        Schema::table('warehouse_document_lines', function (Blueprint $table) {
            $table->string('name', 255)->change();
            $table->string('unit', 30)->change();
        });
    }

    public function down(): void
    {
        Schema::table('project_requirements', fn (Blueprint $table) => $table->dropConstrainedForeignId('warehouse_item_id'));
        Schema::table('warehouse_items', fn (Blueprint $table) => $table->dropColumn('project_requirement_data'));
    }
};
