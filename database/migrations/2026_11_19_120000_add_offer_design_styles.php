<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->string('offer_design_style', 30)->default('classic');
        });
        Schema::table('offers', function (Blueprint $table) {
            $table->string('design_style', 30)->default('classic');
        });
    }

    public function down(): void
    {
        Schema::table('offers', fn (Blueprint $table) => $table->dropColumn('design_style'));
        Schema::table('company_settings', fn (Blueprint $table) => $table->dropColumn('offer_design_style'));
    }
};
