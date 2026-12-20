<?php

declare(strict_types=1);

namespace Clicktrack;

use RuntimeException;

/**
 * Applies database/migrations/{driver}/NNNN_name.sql files in order and records
 * each one in the `migrations` table, so upgrades only run what is new.
 */
final class Migrator
{
    public function migrateIfNeeded(): void
    {
        if ($this->pending() !== []) $this->migrate();
    }

    /** @return string[] names of migrations that were applied */
    public function migrate(): array
    {
        $this->ensureTable();
        $pdo = Database::connection();
        $applied = [];
        foreach ($this->pending() as $name => $file) {
            $sql = (string) file_get_contents($file);
            foreach ($this->split($sql) as $statement) {
                $pdo->exec($statement);
            }
            $stmt = $pdo->prepare('INSERT INTO migrations (name, applied_at) VALUES (?, ?)');
            $stmt->execute([$name, now()]);
            $applied[] = $name;
        }
        return $applied;
    }

    /** @return array<string,string> name => file path */
    public function pending(): array
    {
        $all = $this->available();
        if ($all === []) throw new RuntimeException('No migration files found for driver ' . Database::driver());
        $done = $this->applied();
        return array_diff_key($all, array_flip($done));
    }

    /** @return string[] */
    public function applied(): array
    {
        try {
            return array_map('strval', Database::connection()->query('SELECT name FROM migrations ORDER BY name')->fetchAll(\PDO::FETCH_COLUMN));
        } catch (\PDOException) {
            return [];
        }
    }

    /** @return array<string,string> */
    public function available(): array
    {
        $dir = base_path('database/migrations/' . Database::driver());
        $files = glob($dir . '/*.sql') ?: [];
        sort($files, SORT_STRING);
        $out = [];
        foreach ($files as $file) $out[basename($file, '.sql')] = $file;
        return $out;
    }

    private function ensureTable(): void
    {
        $type = Database::driver() === 'mysql' ? 'VARCHAR(190)' : 'TEXT';
        $time = Database::driver() === 'mysql' ? 'DATETIME' : 'TEXT';
        Database::connection()->exec("CREATE TABLE IF NOT EXISTS migrations (name {$type} PRIMARY KEY, applied_at {$time} NOT NULL)");
    }

    /** Split a SQL file on semicolons at line ends, dropping comment-only lines. */
    private function split(string $sql): array
    {
        $lines = array_filter(
            preg_split('/\R/', $sql) ?: [],
            static fn (string $line): bool => !str_starts_with(ltrim($line), '--')
        );
        $parts = preg_split('/;\s*(?:\R|$)/', implode("\n", $lines)) ?: [];
        return array_values(array_filter(array_map('trim', $parts), static fn (string $s): bool => $s !== ''));
    }
}
