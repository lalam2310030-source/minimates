<?php

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

// Run with APP_ENV=testing and DB_DATABASE pointing to the isolated browser database.
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$expected = storage_path('framework/testing/authentication.sqlite');
if (! app()->environment('testing') || DB::getDriverName() !== 'sqlite'
    || realpath(DB::connection()->getDatabaseName()) !== realpath($expected)) {
    throw new RuntimeException('Browser fixtures require the dedicated testing SQLite database.');
}

$accounts = [];
foreach (['customer', 'provider', 'admin'] as $role) {
    $password = bin2hex(random_bytes(16));
    $user = User::factory()->create([
        'name' => 'Browser '.ucfirst($role),
        'email' => $role.'-'.bin2hex(random_bytes(6)).'@example.test',
        'account_type' => $role, 'password' => $password,
    ]);
    $accounts[$role] = ['email' => $user->email, 'password' => $password];
}
$directory = storage_path('app/private/design-qa');
is_dir($directory) || mkdir($directory, 0700, true);
file_put_contents($directory.'/authentication-fixtures.json', json_encode($accounts, JSON_THROW_ON_ERROR));
echo "Synthetic browser accounts prepared in the isolated testing database.\n";
