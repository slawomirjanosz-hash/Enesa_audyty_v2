<?php

use App\Modules\Orders\Services\OrderDocumentSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        app(OrderDocumentSchema::class)->ensure();
    }

    public function down(): void
    {
        Schema::dropIfExists('order_message_document_versions');
        Schema::table('legal_task_drafts', fn (Blueprint $t) => $t->dropColumn('generated_document_id'));
        Schema::table('legal_case_drafts', fn (Blueprint $t) => $t->dropColumn('generated_document_id'));
    }
};
