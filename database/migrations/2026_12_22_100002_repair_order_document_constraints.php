<?php

use App\Modules\Orders\Services\OrderDocumentSchema;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(OrderDocumentSchema::class)->ensure();
    }

    public function down(): void
    {
        // The repair only restores intended constraints; rollback keeps data.
    }
};
