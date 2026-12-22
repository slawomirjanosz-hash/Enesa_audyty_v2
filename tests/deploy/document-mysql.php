<?php

use App\Modules\Orders\Services\OrderDocumentSchema;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (($argv[1] ?? null) === '--bootstrap-only') {
    echo 'BOOTSTRAP_OK'.PHP_EOL;
    exit(0);
}

if (getenv('GITHUB_ACTIONS') !== 'true' || DB::getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'document_engine_tests') {
    throw new RuntimeException('This test requires the disposable GitHub MySQL service.');
}
foreach (['legal_task_drafts', 'legal_case_drafts', 'legal_order_messages'] as $table) {
    Schema::create($table, fn (Blueprint $t) => $t->id());
}
$central = require __DIR__.'/../../database/migrations/2026_12_22_100000_create_document_engine.php';
$central->up();
$adapter = require __DIR__.'/../../database/migrations/2026_12_22_100001_connect_order_documents.php';
$adapter->up();
DB::table('legal_task_drafts')->insert(['id' => 1, 'generated_document_id' => 17]);
// Reproduce a partially committed MySQL migration with the draft data intact.
Schema::drop('order_message_document_versions');
Schema::create('order_message_document_versions', function (Blueprint $t) {
    $t->id();
    $t->unsignedBigInteger('order_message_id');
    $t->unsignedBigInteger('generated_document_version_id');
    $t->unsignedBigInteger('requested_by');
});
app(OrderDocumentSchema::class)->ensure();
app(OrderDocumentSchema::class)->ensure();
$repair = require __DIR__.'/../../database/migrations/2026_12_22_100002_repair_order_document_constraints.php';
$repair->up();
if (DB::table('legal_task_drafts')->value('generated_document_id') !== 17
    || count(Schema::getForeignKeys('order_message_document_versions')) !== 2
    || ! Schema::hasIndex('order_message_document_versions', ['order_message_id', 'generated_document_version_id'], 'unique')) {
    throw new RuntimeException('The MySQL migration did not preserve data and restore constraints.');
}
foreach (Schema::getIndexes('order_message_document_versions') as $index) {
    if (strlen($index['name']) > 64) {
        throw new RuntimeException('MySQL index name exceeds the engine limit.');
    }
}
echo json_encode(['driver' => 'mysql', 'schema_created' => true, 'partial_migration_recovered' => true, 'existing_data_preserved' => true]).PHP_EOL;
