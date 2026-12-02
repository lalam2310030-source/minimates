<?php

// F7: provision and verify only inside a separately named MariaDB QA database.
use App\Features\BidAcceptance\BidAcceptanceService;
use App\Features\TaskAssignment\TaskAssignmentService;
use App\Features\TaskProgress\TaskProgressService;
use App\Models\User;
use Illuminate\Console\OutputStyle;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Question\Question;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$mode = $argv[1] ?? 'init';
$directory = storage_path('app/private/admin-auth-qa');
$contextPath = $directory.'/context.json';
if (DB::getDriverName() !== 'mysql') {
    throw new RuntimeException('MariaDB/MySQL is required.');
}
$workingDigest = hash('sha256', json_encode(DB::table('users')->orderBy('id')->get(), JSON_THROW_ON_ERROR));
if ($mode === 'init') {
    if (is_file($contextPath)) {
        throw new RuntimeException('QA context exists. Archive it before a new run.');
    }
    if (! is_dir($directory)) {
        mkdir($directory, 0700, true);
    }
    $database = 'minimates_f7_qa_'.bin2hex(random_bytes(6));
    DB::statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $context = ['database' => $database, 'working_users_digest' => $workingDigest];
} else {
    $context = json_decode(file_get_contents($contextPath), true, flags: JSON_THROW_ON_ERROR);
    $database = $context['database'];
}
if (! preg_match('/^minimates_f7_qa_[a-f0-9]{12}$/D', $database) || $database === DB::getDatabaseName()) {
    throw new RuntimeException('Refusing unverified QA database.');
}
if ($mode === 'verify' && $workingDigest !== $context['working_users_digest']) {
    throw new RuntimeException('Working user records changed since QA initialization; review them.');
}
config(['database.connections.mysql.database' => $database, 'database.connections.mysql.url' => null]);
DB::purge('mysql');
if ($mode === 'init') {
    Artisan::call('migrate', ['--force' => true]);
    Schema::create('cache', function (Blueprint $table) {
        $table->string('key')->primary();
        $table->mediumText('value');
        $table->integer('expiration');
    });
    foreach (['customer', 'provider'] as $role) {
        $password = 'Aa1!'.bin2hex(random_bytes(16));
        $user = User::factory()->create(['name' => ucfirst($role).' F7 QA', 'email' => $role.'@f7.example.test', 'account_type' => $role, 'password' => $password]);
        $context['accounts'][$role] = ['id' => $user->id, 'email' => $user->email, 'password' => $password];
    }
    $password = 'Aa1!'.bin2hex(random_bytes(16));
    // Scripted console IO runs the real command and validation against MariaDB.
    // Answers stay in memory; the harness verifies hidden password question settings.
    $input = new ArrayInput([]);
    $input->setStream(fopen('php://memory', 'r+'));
    $input->setInteractive(true);
    $buffer = new BufferedOutput;
    $output = new class($input, $buffer) extends OutputStyle
    {
        public array $answers = [];

        public function askQuestion(Question $question): mixed
        {
            if (str_contains(strtolower($question->getQuestion()), 'password')
                && (! $question->isHidden() || $question->isHiddenFallback() || $question->isTrimmable())) {
                throw new RuntimeException('Unsafe password prompt.');
            }

            return $this->answers[$question->getQuestion()] ?? throw new RuntimeException('Unexpected prompt.');
        }
    };
    $output->answers = [
        'Administrator name' => 'Administrator F7 QA', 'Administrator email' => 'operator@f7.example.test',
        'Administrator phone' => '01712345678', 'Administrator password' => $password, 'Confirm administrator password' => $password,
    ];
    $command = Artisan::all()['minimates:admin-create'];
    if ($command->run($input, $output) !== 0 || str_contains($buffer->fetch(), $password)) {
        throw new RuntimeException('Admin command failed or exposed the password.');
    }
    $admin = User::where('email', 'operator@f7.example.test')->sole();
    if (! $admin->isAdmin() || ! Hash::check($password, $admin->password)) {
        throw new RuntimeException('Provisioned role/hash verification failed.');
    }
    $context['accounts']['admin'] = ['id' => $admin->id, 'email' => $admin->email, 'password' => $password];
    $customer = User::findOrFail($context['accounts']['customer']['id']);
    $provider = User::findOrFail($context['accounts']['provider']['id']);
    $post = $customer->biddingPosts()->create([
        'title' => 'F1-F6 regression plumbing task', 'category' => 'plumbing', 'description' => 'Repair and inspect all the kitchen plumbing.',
        'location' => 'Dhaka', 'budget_min' => 500, 'budget_max' => 2000,
        'preferred_date' => today()->addDays(3), 'bidding_deadline' => now()->addDay(),
    ]);
    $bid = $provider->bids()->create(['post_id' => $post->id, 'amount' => '950.25', 'message' => 'I can repair the plumbing with my own tools.', 'status' => 'submitted']);
    $assignment = app(BidAcceptanceService::class)->accept($customer, $post->id, $bid->id);
    app(TaskAssignmentService::class)->acknowledge($provider, $assignment->id);
    app(TaskProgressService::class)->perform($provider, $assignment->id, 'start', 0);
    app(TaskProgressService::class)->perform($provider, $assignment->id, 'addProgress', 1, 'Inspected the pipe and identified the faulty tap.');
    $context['task'] = $post->id;
    $context['bid'] = $bid->id;
    $context['assignment'] = $assignment->id;
    file_put_contents($contextPath, json_encode($context, JSON_PRETTY_PRINT));
    echo 'PASS: real admin provisioning command created a hashed administrator in isolated MariaDB database '.$database.'.'.PHP_EOL;
} elseif ($mode === 'verify') {
    $admin = User::findOrFail($context['accounts']['admin']['id']);
    if (! $admin->isAdmin() || ! Hash::check($context['accounts']['admin']['password'], $admin->password)
        || User::where('account_type', 'admin')->count() !== 1
        || ! User::findOrFail($context['accounts']['customer']['id'])->isCustomer()
        || ! User::findOrFail($context['accounts']['provider']['id'])->isProvider()) {
        throw new RuntimeException('Role/hash preservation verification failed.');
    }
    echo 'PASS: MariaDB admin role/hash, one administrator, unchanged customer/provider roles and unchanged working user records/password hashes.'.PHP_EOL;
} elseif ($mode === 'console-check') {
    // Real terminal IO, including Windows masked input; roll back the disposable user.
    DB::beginTransaction();
    try {
        $result = Artisan::all()['minimates:admin-create']->run(new ArgvInput(['artisan']), new ConsoleOutput);
        $admin = User::where('email', 'terminal-check@f7.example.test')->first();
        if ($result !== 0 || ! $admin?->isAdmin() || ! Hash::check($context['accounts']['admin']['password'], $admin->password)) {
            throw new RuntimeException('Interactive provisioning did not preserve the entered password.');
        }
        echo 'PASS: real terminal provisioning saved an exact matching password hash; disposable user rolled back.'.PHP_EOL;
    } finally {
        DB::rollBack();
    }
} elseif ($mode === 'reset-qa-cache') {
    // Only the verified random QA database; permits independent browser scenarios.
    DB::table('cache')->delete();
    echo 'Cleared isolated QA cache.'.PHP_EOL;
} elseif ($mode === 'serve') {
    foreach (['DB_DATABASE' => $database, 'DB_URL' => '', 'APP_URL' => 'http://127.0.0.1:8097', 'SESSION_DRIVER' => 'file', 'CACHE_STORE' => 'database'] as $key => $value) {
        putenv($key.'='.$value);
        $_ENV[$key] = $_SERVER[$key] = $value;
    }
    config(['app.url' => 'http://127.0.0.1:8097', 'session.driver' => 'file', 'cache.default' => 'database']);
    Artisan::call('serve', ['--host' => '127.0.0.1', '--port' => 8097, '--no-reload' => true]);
} else {
    throw new InvalidArgumentException('Use init, verify, console-check, reset-qa-cache or serve.');
}
