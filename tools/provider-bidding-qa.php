<?php

use App\Features\ProviderBidding\BidService;
use App\Models\Bid;
use App\Models\BiddingPost;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// F3 browser/concurrency QA. Creates a new MariaDB database; never resets or seeds the working database.
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$mode = $argv[1] ?? 'init';
$directory = storage_path('app/private/provider-bidding-qa');
$contextPath = $directory.'/context.json';
if ($mode === 'init') {
    if (is_file($contextPath)) {
        throw new RuntimeException('An isolated QA context already exists; review it before starting a new run.');
    }
    if (DB::getDriverName() !== 'mysql') {
        throw new RuntimeException('This QA helper requires the configured MariaDB/MySQL connection.');
    }
    if (! is_dir($directory)) {
        mkdir($directory, 0700, true);
    }
    $database = 'minimates_f3_qa_'.bin2hex(random_bytes(6));
    DB::statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $context = ['database' => $database];
    file_put_contents($contextPath, json_encode($context, JSON_PRETTY_PRINT));
} else {
    $context = json_decode(file_get_contents($contextPath), true, flags: JSON_THROW_ON_ERROR);
    $database = $context['database'];
}
if (! preg_match('/^minimates_f3_qa_[a-f0-9]{12}$/D', $database) || $database === DB::getDatabaseName()) {
    throw new RuntimeException('Refusing to use an unverified QA database.');
}
config(['database.connections.mysql.database' => $database, 'database.connections.mysql.url' => null]);
DB::purge('mysql');
DB::setDefaultConnection('mysql');
if ($mode === 'init') {
    Artisan::call('migrate', ['--force' => true]);
    foreach (['customer', 'provider', 'other_customer', 'other_provider'] as $label) {
        $type = str_contains($label, 'customer') ? 'customer' : 'provider';
        $user = User::factory()->create([
            'name' => ucwords(str_replace('_', ' ', $label)).' QA',
            'email' => $label.'@f3.example.test', 'account_type' => $type,
        ]);
        $context['accounts'][$label] = ['id' => $user->id, 'email' => $user->email, 'password' => 'password'];
    }
    $task = new BiddingPost;
    $task->forceFill([
        'customer_id' => $context['accounts']['customer']['id'], 'title' => 'Concurrent proposal QA task',
        'category' => 'plumbing', 'description' => 'A dedicated task for testing concurrent duplicate submissions.',
        'location' => 'Dhaka', 'budget_min' => 500, 'budget_max' => 2000,
        'preferred_date' => today()->addDays(3), 'bidding_deadline' => now()->addDay(), 'status' => 'open',
    ])->save();
    $context['race_task'] = $task->id;
    $context['preferred_date'] = today()->addDays(3)->format('Y-m-d');
    $context['bidding_deadline'] = now()->addDay()->format('Y-m-d\TH:i');
    file_put_contents($contextPath, json_encode($context, JSON_PRETTY_PRINT));
    echo 'Created isolated MariaDB QA database: '.$database.PHP_EOL;
} elseif ($mode === 'race-submit') {
    try {
        $bid = app(BidService::class)->submit(
            User::findOrFail($context['accounts']['other_provider']['id']), $context['race_task'],
            ['amount' => '950.25', 'message' => 'Concurrent test proposal with a valid detailed message.']
        );
        echo 'Created bid #'.$bid->id.PHP_EOL;
    } catch (ValidationException $exception) {
        echo 'Rejected duplicate safely: '.json_encode($exception->errors()).PHP_EOL;
    }
} elseif ($mode === 'verify') {
    $raceCount = Bid::where('post_id', $context['race_task'])->count();
    $bid = Bid::where('provider_id', $context['accounts']['provider']['id'])->sole();
    if ($raceCount !== 1 || $bid->status !== 'withdrawn' || $bid->amount !== '3000.50') {
        throw new RuntimeException('QA persistence verification failed.');
    }
    echo json_encode(['driver' => 'mysql', 'database' => $database, 'race_bid_count' => $raceCount,
        'browser_bid_id' => $bid->id, 'browser_bid_status' => $bid->status, 'browser_bid_amount' => $bid->amount], JSON_PRETTY_PRINT).PHP_EOL;
} else {
    throw new InvalidArgumentException('Use init, race-submit or verify.');
}
