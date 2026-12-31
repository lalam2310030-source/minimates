<?php

// Isolated MariaDB/browser QA. Never migrates or truncates the working database.
use App\Features\BidAcceptance\BidAcceptanceService;
use App\Features\TaskAssignment\TaskAssignmentService;
use App\Features\TaskProgress\TaskProgressService;
use App\Models\TaskAssignment;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$mode = $argv[1] ?? 'init';
$directory = storage_path('app/private/task-progress-qa');
$contextPath = $directory.'/context.json';
if (DB::getDriverName() !== 'mysql') {
    throw new RuntimeException('MariaDB/MySQL is required.');
}
if ($mode === 'init') {
    if (is_file($contextPath)) {
        throw new RuntimeException('QA context exists; retain it or archive it before a new run.');
    }
    if (! is_dir($directory)) {
        mkdir($directory, 0700, true);
    }
    $database = 'minimates_f6_qa_'.bin2hex(random_bytes(6));
    DB::statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $context = ['database' => $database];
} else {
    $context = json_decode(file_get_contents($contextPath), true, flags: JSON_THROW_ON_ERROR);
    $database = $context['database'];
}
if (! preg_match('/^minimates_f6_qa_[a-f0-9]{12}$/D', $database) || $database === DB::getDatabaseName()) {
    throw new RuntimeException('Refusing unverified QA database.');
}
config(['database.connections.mysql.database' => $database, 'database.connections.mysql.url' => null]);
DB::purge('mysql');
$service = app(TaskProgressService::class);
$fixture = function () use (&$context): TaskAssignment {
    $customer = User::findOrFail($context['accounts']['customer']['id']);
    $provider = User::findOrFail($context['accounts']['provider_a']['id']);
    $post = $customer->biddingPosts()->create([
        'title' => 'Isolated F6 transaction test', 'category' => 'plumbing', 'description' => 'Repair and inspect the kitchen plumbing.',
        'location' => 'Dhaka', 'budget_min' => 500, 'budget_max' => 2000,
        'preferred_date' => today()->addDays(3), 'bidding_deadline' => now()->addDay(),
    ]);
    $bid = $provider->bids()->create(['post_id' => $post->id, 'amount' => '950.25', 'message' => 'I can repair the plumbing with my own tools.', 'status' => 'submitted']);
    $assignment = app(BidAcceptanceService::class)->accept($customer, $post->id, $bid->id);

    return app(TaskAssignmentService::class)->acknowledge($provider, $assignment->id);
};
if ($mode === 'init') {
    Artisan::call('migrate', ['--force' => true]);
    foreach (['customer', 'provider_a', 'provider_b', 'other_customer'] as $label) {
        $user = User::factory()->create(['name' => ucwords(str_replace('_', ' ', $label)).' F6 QA', 'email' => $label.'@f6.example.test', 'account_type' => str_contains($label, 'provider') ? 'provider' : 'customer']);
        $context['accounts'][$label] = ['id' => $user->id, 'email' => $user->email, 'password' => 'password'];
    }
    $context['preferred_date'] = today()->addDays(3)->format('Y-m-d');
    $context['bidding_deadline'] = now()->addDay()->format('Y-m-d\TH:i');
    file_put_contents($contextPath, json_encode($context, JSON_PRETTY_PRINT));
    echo 'Created isolated MariaDB database '.$database.PHP_EOL;
} elseif ($mode === 'worker') {
    [, , $id, $action, $version, $start] = $argv;
    while (microtime(true) < (float) $start) {
        usleep(1000);
    }
    $assignment = TaskAssignment::findOrFail((int) $id);
    $actor = in_array($action, ['confirmCompletion', 'requestRevision'], true) ? $assignment->post->customer : $assignment->provider;
    try {
        $service->perform($actor, $assignment->id, $action, (int) $version, 'An isolated concurrency test note.');
        echo 'saved';
    } catch (ValidationException) {
        echo 'rejected';
    }
} elseif ($mode === 'race-check') {
    foreach ([['start', 'start'], ['submitCompletion', 'submitCompletion'], ['confirmCompletion', 'requestRevision'], ['confirmCompletion', 'confirmCompletion'], ['submitCompletion', 'addProgress']] as $actions) {
        $assignment = $fixture();
        if ($actions[0] !== 'start') {
            $assignment = $service->perform($assignment->provider, $assignment->id, 'start', 0);
        }
        if ($actions[0] === 'confirmCompletion') {
            $assignment = $service->perform($assignment->provider, $assignment->id, 'submitCompletion', 1, 'All plumbing has been repaired.');
        }
        $before = $assignment->statusHistory()->count();
        $start = microtime(true) + 1;
        $workers = [];
        foreach ($actions as $action) {
            $process = proc_open([PHP_BINARY, __FILE__, 'worker', (string) $assignment->id, $action, (string) $assignment->progress_version, (string) $start], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            if (! is_resource($process)) {
                throw new RuntimeException('Could not start worker.');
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
                throw new RuntimeException('Worker failed: '.$error);
            }
        }
        sort($results);
        if ($results !== ['rejected', 'saved'] || $assignment->fresh()->progress_version !== $assignment->progress_version + 1
            || $assignment->statusHistory()->count() !== $before + 1) {
            throw new RuntimeException('Race consistency failed: '.json_encode($results));
        }
        echo 'PASS MariaDB race: '.implode(' vs ', $actions).'; one write and one history event.'.PHP_EOL;
    }
    $assignment = $fixture();
    DB::unprepared("CREATE TRIGGER reject_f6_history BEFORE INSERT ON task_status_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'isolated history failure'");
    try {
        $service->perform($assignment->provider, $assignment->id, 'start', 0);
        throw new RuntimeException('Expected injected history failure.');
    } catch (QueryException) {
        if ($assignment->fresh()->status !== 'acknowledged' || $assignment->fresh()->started_at !== null || $assignment->statusHistory()->count() !== 1) {
            throw new RuntimeException('MariaDB transaction rollback failed.');
        }
        echo 'PASS MariaDB rollback: failed history insert leaves status and timestamps unchanged.'.PHP_EOL;
    } finally {
        DB::unprepared('DROP TRIGGER reject_f6_history');
    }
} elseif ($mode === 'verify-browser') {
    $result = json_decode(file_get_contents($directory.'/browser-result.json'), true, flags: JSON_THROW_ON_ERROR);
    $a = TaskAssignment::findOrFail($result['assignmentId']);
    if ($a->status !== 'completed' || ! $a->started_at || ! $a->completed_at || $a->acceptedBid->amount !== '950.25'
        || $a->progressUpdates()->count() !== 2 || $a->statusHistory()->where('action', 'completion_submitted')->count() !== 2
        || $a->statusHistory()->where('action', 'correction_requested')->count() !== 1
        || TaskAssignment::where('post_id', $a->post_id)->count() !== 1) {
        throw new RuntimeException('Browser database verification failed.');
    }
    echo 'PASS MariaDB persistence: one original assignment, unchanged winner/price, two progress notes, two completion submissions, correction and final confirmation.'.PHP_EOL;
} elseif ($mode === 'serve') {
    foreach (['DB_DATABASE' => $database, 'DB_URL' => '', 'APP_URL' => 'http://127.0.0.1:8096', 'SESSION_DRIVER' => 'file', 'CACHE_STORE' => 'array'] as $key => $value) {
        putenv($key.'='.$value);
        $_ENV[$key] = $_SERVER[$key] = $value;
    }
    config(['app.url' => 'http://127.0.0.1:8096', 'session.driver' => 'file', 'cache.default' => 'array']);
    Artisan::call('serve', ['--host' => '127.0.0.1', '--port' => 8096, '--no-reload' => true]);
} else {
    throw new InvalidArgumentException('Use init, race-check, verify-browser or serve.');
}
