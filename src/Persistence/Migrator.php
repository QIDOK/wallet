<?php

declare(strict_types=1);

namespace Wallet\Persistence;

use PDO;
use RuntimeException;

/**
 * Minimal migration runner. Migrations are php files in a directory,
 * each returning a Migration object, applied in filename order and
 * tracked in the migrations table. No framework needed for that.
 */
final class Migrator
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly string $directory,
    ) {
    }

    /**
     * @return list<string> names of migrations applied during this run
     */
    public function migrate(): array
    {
        $this->ensureMigrationsTable();

        $applied = $this->pdo
            ->query('SELECT name FROM migrations')
            ->fetchAll(PDO::FETCH_COLUMN);

        $pending = [];

        foreach ($this->migrationFiles() as $file) {
            $name = basename($file, '.php');

            if (! in_array($name, $applied, true)) {
                $pending[$name] = $file;
            }
        }

        ksort($pending);
        $ran = [];

        foreach ($pending as $name => $file) {
            $migration = require $file;

            if (! $migration instanceof Migration) {
                throw new RuntimeException("{$file} did not return a Migration");
            }

            $this->pdo->beginTransaction();

            try {
                $migration->up($this->pdo);
                $this->pdo
                    ->prepare('INSERT INTO migrations (name, applied_at) VALUES (?, ?)')
                    ->execute([$name, time()]);
                $this->pdo->commit();
            } catch (\Throwable $e) {
                $this->pdo->rollBack();

                throw new RuntimeException("Migration {$name} failed: ".$e->getMessage(), previous: $e);
            }

            $ran[] = $name;
        }

        return $ran;
    }

    /**
     * @return list<string>
     */
    private function migrationFiles(): array
    {
        $files = glob($this->directory.'/*.php');

        return $files === false ? [] : $files;
    }

    private function ensureMigrationsTable(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS migrations (
                name VARCHAR(255) PRIMARY KEY,
                applied_at BIGINT NOT NULL
            )',
        );
    }
}
