<?php

declare(strict_types=1);

/**
 * Check that this server can run Clicktrack.
 *
 *   php cli/doctor.php
 *
 * Exits with 1 if any required check fails. Warnings do not fail.
 */

use Clicktrack\Bootstrap;
use Clicktrack\Database;
use Clicktrack\Migrator;
use Clicktrack\Services\WorkerStatus;

if (version_compare(PHP_VERSION, '8.2.0', '<')) {
    fwrite(STDERR, '[FAIL] PHP 8.2 or newer is required (found ' . PHP_VERSION . ").\n");
    exit(1);
}

require_once dirname(__DIR__) . '/src/Bootstrap.php';

$results = [];
$add = static function (string $level, string $label, string $detail = '') use (&$results): void {
    $results[] = [$level, $label, $detail];
};

try {
    Bootstrap::boot(false);
    $add('OK', 'Configuration loaded', 'Clicktrack ' . Bootstrap::VERSION);
} catch (Throwable $e) {
    fwrite(STDERR, '[FAIL] Boot failed: ' . $e->getMessage() . "\n");
    exit(1);
}

$add('OK', 'PHP version', PHP_VERSION);
$driver = Database::driver();
foreach (['pdo' => true, $driver === 'mysql' ? 'pdo_mysql' : 'pdo_sqlite' => true, 'openssl' => true, 'curl' => false, 'mbstring' => false] as $ext => $required) {
    $loaded = extension_loaded($ext);
    $add($loaded ? 'OK' : ($required ? 'FAIL' : 'WARN'), $ext . ' extension', $loaded ? 'loaded' : ($required ? 'missing' : 'missing (optional, a fallback is used)'));
}

foreach (['storage', 'storage/database', 'storage/logs', 'storage/cache'] as $dir) {
    $add(is_writable(base_path($dir)) ? 'OK' : 'FAIL', $dir . ' writable');
}

$key = (string) config('app.key', '');
$source = env('APP_KEY') && !is_file(base_path('storage/app.key')) ? 'APP_KEY' : (is_file(base_path('storage/app.key')) ? 'storage/app.key (back this file up!)' : 'APP_KEY');
$add(strlen($key) >= 32 ? 'OK' : 'FAIL', 'Encryption key', strlen($key) >= 32 ? $source : 'too short');

$url = (string) config('app.url', '');
$add(filter_var($url, FILTER_VALIDATE_URL) ? (str_contains($url, 'localhost') || str_contains($url, '127.0.0.1') ? 'WARN' : 'OK') : 'FAIL', 'APP_URL', $url . (str_contains($url, 'localhost') ? ' (ping URLs will only work on this machine)' : ''));

if (config('app.env') === 'production' && config('app.debug')) $add('WARN', 'APP_DEBUG', 'enabled in production');

try {
    Database::connection()->query('SELECT 1');
    $add('OK', 'Database connection', $driver);
    $pending = (new Migrator())->pending();
    $add($pending === [] ? 'OK' : 'WARN', 'Migrations', $pending === [] ? 'up to date' : count($pending) . ' pending — run php cli/migrate.php');
    if ($pending === []) {
        $worker = new WorkerStatus();
        $add($worker->isRunning() ? 'OK' : 'WARN', 'Worker', $worker->isRunning() ? 'last seen ' . time_ago($worker->lastBeat()) : 'not running — start php cli/worker.php');
    }
} catch (Throwable $e) {
    $add('FAIL', 'Database connection', $e->getMessage());
}

$mailHost = (string) config('mail.host', '');
$add($mailHost !== '' ? 'OK' : 'WARN', 'Email', $mailHost !== '' ? 'SMTP via ' . $mailHost : 'MAIL_HOST empty, using PHP mail()');

$failed = false;
foreach ($results as [$level, $label, $detail]) {
    $failed = $failed || $level === 'FAIL';
    fwrite(STDOUT, sprintf("[%-4s] %-24s %s\n", $level, $label, $detail));
}
fwrite(STDOUT, $failed ? "\nSome required checks failed.\n" : "\nAll required checks passed.\n");
exit($failed ? 1 : 0);
