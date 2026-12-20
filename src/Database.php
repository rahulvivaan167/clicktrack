<?php

declare(strict_types=1);

namespace Clicktrack;

use PDO;
use PDOException;
use RuntimeException;

final class Database
{
    private static ?PDO $pdo = null;

    public static function connection(): PDO
    {
        if (self::$pdo instanceof PDO) return self::$pdo;
        $driver = self::driver();
        try {
            if ($driver === 'sqlite') {
                $path = (string) config('database.sqlite.database');
                if ($path !== ':memory:' && !str_starts_with($path, '/') && !preg_match('/^[A-Za-z]:[\\\\\/]/', $path)) {
                    $path = base_path($path);
                }
                if ($path !== ':memory:' && !is_dir(dirname($path))) mkdir(dirname($path), 0775, true);
                $pdo = new PDO('sqlite:' . $path);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $pdo->exec('PRAGMA foreign_keys = ON');
                $pdo->exec('PRAGMA busy_timeout = 5000');
                if ($path !== ':memory:') $pdo->exec('PRAGMA journal_mode = WAL');
            } elseif ($driver === 'mysql') {
                $cfg = (array) config('database.mysql', []);
                $dsn = sprintf(
                    'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                    $cfg['host'] ?? '127.0.0.1',
                    (int) ($cfg['port'] ?? 3306),
                    $cfg['database'] ?? 'clicktrack',
                    $cfg['charset'] ?? 'utf8mb4'
                );
                // Report matched rows (not only changed rows) so guarded updates behave like SQLite.
                $foundRows = defined('Pdo\\Mysql::ATTR_FOUND_ROWS') ? constant('Pdo\\Mysql::ATTR_FOUND_ROWS') : PDO::MYSQL_ATTR_FOUND_ROWS;
                $pdo = new PDO($dsn, (string) ($cfg['username'] ?? ''), (string) ($cfg['password'] ?? ''), [$foundRows => true]);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $pdo->exec("SET time_zone = '+00:00'");
            } else {
                throw new RuntimeException('Unsupported DB_DRIVER: ' . $driver);
            }
            $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
            return self::$pdo = $pdo;
        } catch (PDOException $e) {
            throw new RuntimeException('Database connection failed: ' . $e->getMessage(), 0, $e);
        }
    }

    public static function driver(): string
    {
        return (string) config('database.driver', 'sqlite');
    }

    /** Run pending migrations if any. Cheap to call on every request. */
    public static function ensureSchema(): void
    {
        (new Migrator())->migrateIfNeeded();
    }

    public static function migrate(): array
    {
        return (new Migrator())->migrate();
    }

    public static function transaction(callable $callback): mixed
    {
        $pdo = self::connection();
        if ($pdo->inTransaction()) return $callback($pdo);
        $pdo->beginTransaction();
        try {
            $result = $callback($pdo);
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public static function reset(): void
    {
        self::$pdo = null;
    }
}
