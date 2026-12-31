<?php

use App\Features\BidAcceptance\BidAcceptanceService;
use App\Features\ProviderBidding\BidService;
use App\Features\TaskAssignment\TaskAssignmentService;
use App\Models\BiddingPost;
use App\Models\TaskAssignment;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$mode = $argv[1] ?? 'init';
$directory = storage_path('app/private/task-assignment-qa');
$contextPath = $directory.'/context.json';
if (DB::getDriverName() !== 'mysql') {
    throw new RuntimeException('MariaDB/MySQL is required.');
}
if ($mode === 'init') {
    if (is_file($contextPath)) {
        throw new RuntimeException('Existing QA context retained; inspect it before another run.');
    }
    if (! is_dir($directory)) {
        mkdir($directory, 0700, true);
    }
    $database = 'minimates_f5_qa_'.bin2hex(random_bytes(6));
    DB::statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $context = ['database' => $database];
} else {
    $context = json_decode(file_get_contents($contextPath), true, flags: JSON_THROW_ON_ERROR);
    $database = $context['database'];
}
if (! preg_match('/^minimates_f5_qa_[a-f0-9]{12}$/D', $database) || $database === DB::getDatabaseName()) {
    throw new RuntimeException('Refusing unverified database.');
}
config(['database.connections.mysql.database' => $database, 'database.connections.mysql.url' => null]);
DB::purge('mysql');
if ($mode === 'init') {
    Artisan::call('migrate', ['--force' => true]);
    foreach (['customer', 'provider_a', 'provider_b', 'other_customer'] as $label) {
        $user = User::factory()->create(['name' => ucwords(str_replace('_', ' ', $label)).' F5 QA', 'email' => $label.'@f5.example.test', 'account_type' => str_contains($label, 'provider') ? 'provider' : 'customer']);
        $context['accounts'][$label] = ['id' => $user->id, 'email' => $user->email, 'password' => 'password'];
    }
    $task = User::findOrFail($context['accounts']['customer']['id'])->biddingPosts()->create([
        'title' => 'Concurrent bid selection QA task', 'category' => 'plumbing',
        'description' => 'A dedicated task for simultaneous acceptance requests.', 'location' => 'Dhaka',
        'budget_min' => 500, 'budget_max' => 2000, 'preferred_date' => today()->addDays(3), 'bidding_deadline' => now()->addDay(),
    ]);
    $context['race_task'] = $task->id;
    foreach (['provider_a', 'provider_b'] as $label) {
        $bid = app(BidService::class)->submit(User::findOrFail($context['accounts'][$label]['id']), $task->id, ['amount' => $label === 'provider_a' ? '900.25' : '1200.50', 'message' => 'I have the tools and skills needed for this kitchen repair.']);
        $context['race_bids'][$label] = $bid->id;
    }
    $context['race_assignment'] = app(BidAcceptanceService::class)->accept(User::findOrFail($context['accounts']['customer']['id']), $context['race_task'], $context['race_bids']['provider_a'])->id;
    $context['preferred_date'] = today()->addDays(3)->format('Y-m-d');
    $context['bidding_deadline'] = now()->addDay()->format('Y-m-d\TH:i');
    file_put_contents($contextPath, json_encode($context, JSON_PRETTY_PRINT));
    echo 'Created isolated MariaDB database '.$database.PHP_EOL;
} elseif ($mode === 'prepare-extra') {
    foreach (['fallback', 'withdrawn'] as $label) {
        $task = BiddingPost::findOrFail($context['race_task'])->replicate();
        $task->title = ucfirst($label).' confirmation QA task';
        $task->status = 'open';
        $task->save();
        $provider = User::findOrFail($context['accounts']['provider_a']['id']);
        $bid = app(BidService::class)->submit($provider, $task->id, ['amount' => '700.25', 'message' => 'An additional proposal for isolated fallback and withdrawal checks.']);
        if ($label === 'withdrawn') {
            app(BidService::class)->withdraw($provider, $bid->id);
        }
        $context[$label.'_task'] = $task->id;
        $context[$label.'_bid'] = $bid->id;
    }
    file_put_contents($contextPath, json_encode($context, JSON_PRETTY_PRINT));
    echo 'Extra isolated fallback and withdrawn fixtures prepared.'.PHP_EOL;
} elseif ($mode === 'race') {
    $label = $argv[2] ?? 'provider_a';
    // A shared scheduled start lets independent PHP workers contend for the same row.
    $start = (float) ($argv[3] ?? microtime(true));
    while (microtime(true) < $start) {
        usleep(1000);
    }
    $assignment = app(TaskAssignmentService::class)->acknowledge(User::findOrFail($context['accounts']['provider_a']['id']), $context['race_assignment']);
    echo $assignment->acknowledged_at->toDateTimeString().PHP_EOL;
} elseif ($mode === 'race-check') {
    $start = microtime(true) + 2;
    $workers = [];
    foreach (['one', 'two'] as $label) {
        $process = proc_open([PHP_BINARY, __FILE__, 'race', $label, (string) $start], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($process)) {
            throw new RuntimeException('Could not start race worker.');
        }
        fclose($pipes[0]);
        $workers[] = [$process, $pipes];
    }
    $results = [];
    foreach ($workers as [$process, $pipes]) {
        $results[] = trim(stream_get_contents($pipes[1]));
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0) {
            throw new RuntimeException('Race worker failed: '.$error);
        }
    }
    $assignment = TaskAssignment::whereKey($context['race_assignment'])->sole();
    if ($results[0] !== $results[1] || $results[0] !== $assignment->acknowledged_at?->toDateTimeString()
        || $assignment->status !== 'acknowledged' || TaskAssignment::where('post_id', $assignment->post_id)->count() !== 1) {
        throw new RuntimeException('Concurrent acknowledgement consistency failed.');
    }
    echo 'PASS: two independent MariaDB workers acknowledged one assignment; identical original timestamps, one row.'.PHP_EOL;
} elseif ($mode === 'verify') {
    $selection = TaskAssignment::where('post_id', $context['race_task'])->sole();
    if ($selection->post->status !== 'closed' || ! in_array($selection->accepted_bid_id, $context['race_bids'], true)
        || $selection->acceptedBid->provider_id !== $selection->provider_id) {
        throw new RuntimeException('Single winner verification failed.');
    }
    echo json_encode(['driver' => 'mysql', 'database' => $database, 'selection_count' => TaskAssignment::where('post_id', $context['race_task'])->count(), 'accepted_bid_id' => $selection->accepted_bid_id, 'post_status' => $selection->post->status], JSON_PRETTY_PRINT).PHP_EOL;
} elseif ($mode === 'verify-browser') {
    $result = json_decode(file_get_contents($directory.'/browser-result.json'), true, flags: JSON_THROW_ON_ERROR);
    $selection = TaskAssignment::where('post_id', $result['taskId'])->sole();
    if ($selection->accepted_bid_id !== $result['bids']['provider_a'] || $selection->acceptedBid->amount !== '950.25'
        || $selection->status !== 'acknowledged' || $selection->acknowledged_at === null
        || $selection->post->status !== 'closed' || $selection->post->bids()->count() !== 2
        || TaskAssignment::where('post_id', $result['taskId'])->count() !== 1) {
        throw new RuntimeException('Browser acknowledgement persistence verification failed.');
    }
    echo 'PASS: MariaDB verified browser winner, amount, two intact proposals, one assignment and persisted acknowledgement.'.PHP_EOL;
} elseif ($mode === 'serve') {
    foreach (['DB_DATABASE' => $database, 'DB_URL' => '', 'APP_URL' => 'http://127.0.0.1:8095', 'SESSION_DRIVER' => 'file', 'CACHE_STORE' => 'array'] as $key => $value) {
        putenv($key.'='.$value);
        $_ENV[$key] = $_SERVER[$key] = $value;
    }
    config(['app.url' => 'http://127.0.0.1:8095', 'session.driver' => 'file', 'cache.default' => 'array']);
    Artisan::call('serve', ['--host' => '127.0.0.1', '--port' => 8095, '--no-reload' => true]);
} else {
    throw new InvalidArgumentException('Use init, prepare-extra, race-check, verify, verify-browser or serve.');
}
