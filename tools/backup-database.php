<?php

// Writes only to ignored private storage. Credentials are never printed or passed on the command line.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (DB::getDriverName() !== 'mysql') {
    throw new RuntimeException('This backup helper requires MySQL/MariaDB.');
}
$config = DB::connection()->getConfig();
$directory = storage_path('app/private/database-backups');
if (! is_dir($directory)) {
    mkdir($directory, 0700, true);
}
$filename = $directory.'/before-f4-'.date('Ymd-His').'.sql';
$credentials = tempnam($directory, 'mysql-');
$quote = fn ($value) => '"'.str_replace(['\\', '"', "\n", "\r"], ['\\\\', '\\"', '\\n', '\\r'], (string) $value).'"';
file_put_contents($credentials, "[client]\nuser=".$quote($config['username'])."\npassword=".$quote($config['password'])."\nhost=".$quote($config['host'])."\nport=".(int) $config['port']."\n");
try {
    $binary = PHP_OS_FAMILY === 'Windows' ? 'C:/xampp/mysql/bin/mysqldump.exe' : 'mysqldump';
    $process = proc_open([$binary, '--defaults-extra-file='.$credentials, '--single-transaction', '--routines', '--triggers', '--result-file='.$filename, $config['database']], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (! is_resource($process)) {
        throw new RuntimeException('Could not start database backup.');
    }
    fclose($pipes[0]);
    stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0 || ! is_file($filename) || filesize($filename) === 0) {
        throw new RuntimeException('Backup failed; no migrations should run. '.$error);
    }
    echo 'Verified database backup: '.$filename.' ('.filesize($filename).' bytes), SHA256 '.hash_file('sha256', $filename).PHP_EOL;
} finally {
    unlink($credentials);
}
