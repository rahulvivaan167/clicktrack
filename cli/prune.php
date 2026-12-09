<?php

declare(strict_types=1);

/**
 * Delete pings, status changes and sent alerts older than the retention period.
 * The worker does this once a day on its own; this command runs it on demand.
 *
 *   php cli/prune.php            use the configured retention period
 *   php cli/prune.php --days=30  override it for this run
 */

use Clicktrack\Bootstrap;
use Clicktrack\Database;
use Clicktrack\Services\Pruner;

require_once dirname(__DIR__) . '/src/Bootstrap.php';
Bootstrap::boot(false);
Database::ensureSchema();

$days = null;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--days=')) $days = max(1, (int) substr($arg, 7));
}

$result = (new Pruner())->run($days);
fwrite(STDOUT, sprintf(
    "Deleted data older than %d days: %d pings, %d status changes, %d alerts, %d rate-limit rows.\n",
    $result['days'],
    $result['pings'],
    $result['flips'],
    $result['notifications'],
    $result['rate_limits']
));
