<?php

/* Feature: Booking browser QA. Explicitly create, inspect or remove only isolated local demo accounts. */

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('local') || DB::connection()->getDriverName() !== 'mysql') {
    throw new RuntimeException('Browser fixtures require a local MySQL/MariaDB environment.');
}

$path = storage_path('app/private/booking-qa/browser-fixtures.json');
$command = $argv[1] ?? '';
$snapshot = function (): array {
    $tables = [];
    foreach (['users', 'bookings', 'bidding_posts', 'bids'] as $table) {
        $columns = Schema::getColumnListing($table);
        $rows = [];
        foreach (DB::table($table)->orderBy('id')->get($columns) as $row) {
            $rows[$row->id] = hash('sha256', json_encode($row));
        }
        $tables[$table] = compact('columns', 'rows');
    }

    return $tables;
};

if ($command === 'create') {
    if (is_file($path)) {
        throw new RuntimeException('A fixture file already exists. Inspect or clean up that run first.');
    }
    if (! Schema::hasColumn('bookings', 'request_key')) {
        throw new RuntimeException('Apply the additive booking migration before creating fixtures.');
    }
    if (! is_dir(dirname($path))) {
        mkdir(dirname($path), 0700, true);
    }
    $fixtures = ['run' => bin2hex(random_bytes(6)), 'date' => now()->addDay()->toDateString(), 'accounts' => [], 'baseline' => $snapshot()];
    DB::transaction(function () use (&$fixtures, $path) {
        foreach (['customer', 'other', 'provider'] as $label) {
            $password = Str::random(40);
            $user = User::create([
                'name' => 'Booking QA '.ucfirst($label),
                'email' => 'booking-qa-'.$fixtures['run'].'-'.$label.'@example.test',
                'phone' => '01700000000', 'password' => $password,
                'account_type' => $label === 'provider' ? 'provider' : 'customer',
            ]);
            $fixtures['accounts'][$label] = ['id' => $user->id, 'email' => $user->email, 'password' => $password];
        }
        if (file_put_contents($path, json_encode($fixtures, JSON_PRETTY_PRINT)) === false) {
            throw new RuntimeException('Could not save the private fixture manifest.');
        }
    });
    echo "Three isolated demo accounts created. Credentials remain in ignored private storage.\n";
    exit;
}

if (! in_array($command, ['inspect', 'cleanup'], true) || ! is_file($path)) {
    throw new RuntimeException('Usage: php tools/booking-browser-fixtures.php create|inspect|cleanup');
}
$fixtures = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
$baseline = $fixtures['baseline'];
$assertOriginals = function () use ($baseline): void {
    foreach ($baseline as $table => $data) {
        foreach ($data['rows'] as $id => $hash) {
            $row = DB::table($table)->where('id', $id)->first($data['columns']);
            if (! $row || ! hash_equals($hash, hash('sha256', json_encode($row)))) {
                throw new RuntimeException('An original record changed; review '.$table.' before cleanup.');
            }
        }
    }
};
$assertOriginals();
$ids = array_column($fixtures['accounts'], 'id');
$bookings = DB::table('bookings')->whereIn('customer_id', $ids)->get(['id', 'customer_id', 'service_catalog_id', 'amount', 'status']);
if ($command === 'inspect') {
    echo json_encode(['driver' => DB::connection()->getDriverName(), 'original_records_unchanged' => true, 'demo_bookings' => $bookings], JSON_PRETTY_PRINT).PHP_EOL;
    exit;
}

DB::transaction(function () use ($fixtures, $baseline, $assertOriginals) {
    foreach ($fixtures['accounts'] as $label => $account) {
        $user = User::whereKey($account['id'])->lockForUpdate()->firstOrFail();
        $expectedEmail = 'booking-qa-'.$fixtures['run'].'-'.$label.'@example.test';
        if ($user->email !== $expectedEmail || isset($baseline['users']['rows'][$user->id])) {
            throw new RuntimeException('Refusing to remove an account outside this demo run.');
        }
        if ($user->biddingPosts()->exists() || DB::table('bids')->where('provider_id', $user->id)->exists()) {
            throw new RuntimeException('Unexpected demo activity exists; review before cleanup.');
        }
        // Only these newly created accounts and their owned demo bookings can be removed.
        $user->bookings()->delete();
        $user->delete();
    }
    $assertOriginals();
});
foreach ($baseline as $table => $data) {
    if (DB::table($table)->count() !== count($data['rows'])) {
        throw new RuntimeException('Unexpected additional records remain in '.$table.'. The fixture manifest was retained.');
    }
}
unlink($path);
echo "Demo accounts/bookings removed. Original records and row counts verified unchanged.\n";
