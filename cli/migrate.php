<?php

declare(strict_types=1);

/**
 * Create or upgrade the database schema.
 *
 *   php cli/migrate.php           apply pending migrations
 *   php cli/migrate.php --status  list applied and pending migrations
 */

use Clicktrack\Bootstrap;
use Clicktrack\Database;
use Clicktrack\Migrator;

require_once dirname(__DIR__) . '/src/Bootstrap.php';
Bootstrap::boot(false);

$migrator = new Migrator();

if (in_array('--status', $argv, true)) {
    $applied = $migrator->applied();
    foreach ($migrator->available() as $name => $_) {
        fwrite(STDOUT, sprintf("[%s] %s\n", in_array($name, $applied, true) ? 'applied' : 'pending', $name));
    }
    exit(0);
}

try {
    $done = Database::migrate();
} catch (Throwable $e) {
    fwrite(STDERR, 'Migration failed: ' . $e->getMessage() . "\n");
    exit(1);
}

if ($done === []) {
    fwrite(STDOUT, "Nothing to migrate. The database is up to date.\n");
} else {
    foreach ($done as $name) fwrite(STDOUT, "Applied {$name}\n");
    fwrite(STDOUT, 'Database ready (' . Database::driver() . ").\n");
}
