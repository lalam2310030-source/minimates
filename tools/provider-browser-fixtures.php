<?php

use App\Models\BiddingPost;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;

// Dedicated SQLite browser database; never connects to the application's MySQL database.
require dirname(__DIR__).'/vendor/autoload.php';
$directory = dirname(__DIR__).'/storage/app/private/provider-qa';
if (! is_dir($directory)) {
    mkdir($directory, 0700, true);
}
$database = $directory.'/browser.sqlite';
if (file_exists($database)) {
    throw new RuntimeException('Browser database already exists. Use a new isolated path or review the existing QA data.');
}
touch($database);
foreach (['APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $database, 'DB_URL' => '', 'SESSION_DRIVER' => 'file', 'CACHE_STORE' => 'array'] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $_SERVER[$key] = $value;
}
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
Artisan::call('migrate', ['--force' => true]);
$provider = User::factory()->create(['name' => 'Ayesha Rahman', 'email' => 'provider@qa.example.test', 'account_type' => 'provider']);
$customer = User::factory()->create(['name' => 'QA Customer']);
for ($i = 1; $i <= 14; $i++) {
    $task = new BiddingPost;
    $task->forceFill([
        'customer_id' => $customer->id, 'title' => $i % 2 ? 'Repair a leaking kitchen tap' : 'Deep clean a two-bedroom apartment',
        'category' => $i % 2 ? 'plumbing' : 'cleaning', 'description' => 'Looking for an experienced professional to help with household maintenance. Please bring the tools needed for the job.',
        'location' => $i % 2 ? 'Dhanmondi, Dhaka' : 'Uttara, Dhaka', 'budget_min' => 500, 'budget_max' => 2500,
        'preferred_date' => today()->addDays(3), 'bidding_deadline' => now()->addDay(), 'status' => 'open',
    ])->save();
    if ($i <= 2) {
        $provider->bids()->create(['post_id' => $task->id, 'amount' => 1200, 'message' => 'I can bring the necessary tools and complete this work.', 'status' => $i === 1 ? 'submitted' : 'withdrawn']);
    }
}
echo 'Created isolated provider browser fixtures.'.PHP_EOL;
