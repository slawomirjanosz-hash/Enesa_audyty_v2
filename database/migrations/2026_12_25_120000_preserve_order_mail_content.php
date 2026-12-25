<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('legal_order_messages', 'mail_content')) {
            Schema::table('legal_order_messages', fn (Blueprint $t) => $t->json('mail_content')->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('legal_order_messages', fn (Blueprint $t) => $t->dropColumn('mail_content'));
    }
};
