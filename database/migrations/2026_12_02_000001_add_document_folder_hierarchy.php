<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['project', 'audit'] as $kind) {
            $tableName = $kind.'_document_folders';
            Schema::table($tableName, function (Blueprint $table) use ($kind, $tableName) {
                $table->foreignId('parent_id')->nullable()->constrained($tableName)->cascadeOnDelete();
                $table->unique([$kind.'_id', 'parent_id', 'name'], $kind.'_folders_parent_name_unique');
                $table->dropUnique([$kind.'_id', 'name']);
            });
        }
    }

    public function down(): void
    {
        foreach (['project', 'audit'] as $kind) {
            if (DB::table($kind.'_document_folders')->whereNotNull('parent_id')->exists()) {
                throw new RuntimeException('Najpierw przenieś lub usuń podkatalogi. Wycofanie migracji nie może utracić struktury katalogów.');
            }
        }
        foreach (['project', 'audit'] as $kind) {
            Schema::table($kind.'_document_folders', function (Blueprint $table) use ($kind) {
                $table->unique([$kind.'_id', 'name']);
                $table->dropUnique($kind.'_folders_parent_name_unique');
                $table->dropConstrainedForeignId('parent_id');
            });
        }
    }
};
