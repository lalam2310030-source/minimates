<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Read-only schema/count audit. Never prints personal data or changes application records.
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$schema = Schema::getFacadeRoot();
echo 'Driver: '.DB::getDriverName().PHP_EOL;
foreach (['users', 'bookings', 'bidding_posts', 'bids', 'provider_profiles'] as $table) {
    if (! $schema->hasTable($table)) {
        echo $table.': absent'.PHP_EOL;

        continue;
    }
    echo json_encode(['table' => $table, 'count' => DB::table($table)->count(), 'columns' => $schema->getColumns($table), 'indexes' => $schema->getIndexes($table)], JSON_PRETTY_PRINT).PHP_EOL;
}
echo 'Provider accounts: '.DB::table('users')->where('account_type', 'provider')->count().PHP_EOL;
