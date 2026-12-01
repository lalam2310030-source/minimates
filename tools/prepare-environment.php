<?php

/*
 * Feature: Local setup.
 * How it works: Creates .env only when missing and generates a key only for an empty application-key setting.
 */
// Setup: preserve an existing environment and encryption key; generate a key only for a new installation.
$root = dirname(__DIR__);
$environment = $root.'/.env';
if (! is_file($environment) && ! copy($root.'/.env.example', $environment)) {
    throw new RuntimeException('Unable to create .env.');
}
if (! preg_match('/^APP_KEY=\s*[^\s\r\n]+/m', file_get_contents($environment))) {
    passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg($root.'/artisan').' key:generate', $status);
    exit($status);
}
echo "Existing .env and application key preserved.\n";
