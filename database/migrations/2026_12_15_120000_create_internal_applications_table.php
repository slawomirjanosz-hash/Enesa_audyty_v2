<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('internal_applications', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('original_filename');
            $table->longText('html_content');
            $table->unsignedInteger('size');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('internal_applications');
    }
};
