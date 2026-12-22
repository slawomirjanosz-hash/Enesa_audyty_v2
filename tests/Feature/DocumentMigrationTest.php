<?php

use App\Modules\Orders\Services\OrderDocumentSchema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

test('document migration resumes partial DDL without dropping existing data or exceeding MySQL names', function () {
    $table = 'order_message_document_versions';
    // Disposable test database: reproduce the exact state after a MySQL DDL
    // failure, with draft columns committed but the pivot missing constraints.
    Schema::drop($table);
    Schema::create($table, function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('order_message_id');
        $t->unsignedBigInteger('generated_document_version_id');
        $t->unsignedBigInteger('requested_by');
    });
    app(OrderDocumentSchema::class)->ensure();
    app(OrderDocumentSchema::class)->ensure();
    expect(Schema::hasColumn('legal_task_drafts', 'generated_document_id'))->toBeTrue();
    expect(Schema::hasColumn('legal_case_drafts', 'generated_document_id'))->toBeTrue();
    expect(Schema::getForeignKeys($table))->toHaveCount(2);
    expect(Schema::hasIndex($table, ['order_message_id', 'generated_document_version_id'], 'unique'))->toBeTrue();
    foreach (Schema::getIndexes($table) as $index) {
        expect(strlen($index['name']))->toBeLessThanOrEqual(64);
    }
});
