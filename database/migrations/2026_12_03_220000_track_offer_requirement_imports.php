<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_requirements', function (Blueprint $table) {
            $table->foreignId('source_offer_id')->nullable()->constrained('offers')->nullOnDelete();
            $table->string('source_offer_row_key', 64)->nullable();
            $table->unique(['project_id', 'source_offer_id', 'source_offer_row_key'], 'project_requirement_offer_row_unique');
        });
    }

    public function down(): void
    {
        Schema::table('project_requirements', function (Blueprint $table) {
            $table->dropUnique('project_requirement_offer_row_unique');
            $table->dropConstrainedForeignId('source_offer_id');
            $table->dropColumn('source_offer_row_key');
        });
    }
};
