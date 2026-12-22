<?php

namespace App\Modules\Orders\Services;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class OrderDocumentSchema
{
    public function ensure(): void
    {
        foreach (['legal_task_drafts', 'legal_case_drafts'] as $table) {
            if (! Schema::hasColumn($table, 'generated_document_id')) {
                Schema::table($table, fn (Blueprint $t) => $t->unsignedBigInteger('generated_document_id')->nullable());
            }
        }
        $table = 'order_message_document_versions';
        if (! Schema::hasTable($table)) {
            Schema::create($table, function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('order_message_id');
                $t->unsignedBigInteger('generated_document_version_id');
                $t->unsignedBigInteger('requested_by');
                $t->foreign('order_message_id', 'omdv_message_fk')->references('id')->on('legal_order_messages')->cascadeOnDelete();
                $t->foreign('generated_document_version_id', 'omdv_version_fk')->references('id')->on('generated_document_versions')->restrictOnDelete();
                $t->unique(['order_message_id', 'generated_document_version_id'], 'omdv_pair_unique');
            });
        }
        // MySQL commits DDL incrementally: an interrupted old migration can leave
        // the columns/table in place without the final constraint or index.
        $foreign = Schema::getForeignKeys($table);
        foreach ([
            ['order_message_id', 'legal_order_messages', 'omdv_message_fk', 'cascade'],
            ['generated_document_version_id', 'generated_document_versions', 'omdv_version_fk', 'restrict'],
        ] as [$column, $target, $name, $delete]) {
            if (! collect($foreign)->contains(fn ($key) => $key['columns'] === [$column])) {
                Schema::table($table, fn (Blueprint $t) => $t->foreign($column, $name)->references('id')->on($target)->onDelete($delete));
            }
        }
        if (! Schema::hasIndex($table, ['order_message_id', 'generated_document_version_id'], 'unique')) {
            Schema::table($table, fn (Blueprint $t) => $t->unique(['order_message_id', 'generated_document_version_id'], 'omdv_pair_unique'));
        }
    }
}
