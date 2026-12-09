<?php

declare(strict_types=1);

/**
 * Background worker: marks late/down checks, sends alerts, and prunes old data daily.
 *
 *   php cli/worker.php             run forever (use systemd or another supervisor)
 *   php cli/worker.php --once      run one pass and exit (for cron, every minute)
 *   php cli/worker.php --limit=50  alerts to send per pass (1-200, default 20)
 *   php cli/worker.php --quiet     only print errors
 */

use Clicktrack\Bootstrap;
use Clicktrack\Database;
use Clicktrack\Services\NotificationDispatcher;
use Clicktrack\Services\Pruner;
use Clicktrack\Services\StatusEvaluator;
use Clicktrack\Services\WorkerStatus;
use Clicktrack\Support\Log;

require_once dirname(__DIR__) . '/src/Bootstrap.php';
Bootstrap::boot(false);
Database::ensureSchema();

$once = in_array('--once', $argv, true);
$quiet = in_array('--quiet', $argv, true);
$limit = 20;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--limit=')) $limit = max(1, min(200, (int) substr($arg, 8)));
}

$say = static function (string $message) use ($quiet): void {
    if (!$quiet) fwrite(STDOUT, '[' . gmdate('Y-m-d H:i:s') . '] ' . $message . "\n");
};

// One worker per host. A second copy exits straight away (safe for cron overlap).
$lock = fopen(base_path('storage/cache/worker.lock'), 'c+');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    if (!$once) fwrite(STDERR, "Another Clicktrack worker is already running.\n");
    exit($once ? 0 : 2);
}

$stop = false;
if (function_exists('pcntl_async_signals')) {
    pcntl_async_signals(true);
    $handler = static function () use (&$stop, $say): void {
        $stop = true;
        $say('Stopping after this pass…');
    };
    pcntl_signal(SIGTERM, $handler);
    pcntl_signal(SIGINT, $handler);
}

$status = new WorkerStatus();
$evaluator = new StatusEvaluator();
$dispatcher = new NotificationDispatcher();
$pruner = new Pruner();
$sleep = max(1, (int) config('app.worker_sleep', 15));

$say('Clicktrack worker started' . ($once ? ' (single pass)' : ", checking every {$sleep}s") . '.');

do {
    try {
        $status->beat();

        $changes = $evaluator->run();
        if ($changes['late'] || $changes['down'] || $changes['runtime']) {
            $say(sprintf('Status: %d late, %d down, %d over run-time limit', $changes['late'], $changes['down'], $changes['runtime']));
        }

        $sent = $dispatcher->run($limit);
        if ($sent['sent'] || $sent['failed'] || $sent['retrying']) {
            $say(sprintf('Alerts: %d sent, %d retrying, %d failed', $sent['sent'], $sent['retrying'], $sent['failed']));
        }

        if ($pruner->isDue()) {
            $pruned = $pruner->run();
            $say(sprintf('Pruned data older than %d days: %d pings, %d status changes, %d alerts', $pruned['days'], $pruned['pings'], $pruned['flips'], $pruned['notifications']));
        }
    } catch (Throwable $e) {
        Log::error('Worker pass failed: ' . $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
        fwrite(STDERR, '[' . gmdate('Y-m-d H:i:s') . '] Error: ' . $e->getMessage() . "\n");
        // Drop the connection so a lost database link is re-opened next pass.
        Database::reset();
    }

    if ($once || $stop) break;
    for ($i = 0; $i < $sleep && !$stop; $i++) sleep(1);
} while (!$stop);

flock($lock, LOCK_UN);
fclose($lock);
$say('Worker stopped.');
