<?php

declare(strict_types=1);

namespace Wallet\Tests\Integration;

use PDO;
use PHPUnit\Framework\TestCase;
use Wallet\Persistence\Connection;
use Wallet\Persistence\Migrator;

/**
 * Integration tests run against a real postgres - the whole point is
 * exercising FOR UPDATE locking, so sqlite would not prove anything.
 * Set WALLET_TEST_DSN to run them, they skip otherwise.
 */
abstract class IntegrationTestCase extends TestCase
{
    protected PDO $pdo;

    protected function setUp(): void
    {
        $dsn = getenv('WALLET_TEST_DSN');

        if ($dsn === false || $dsn === '') {
            $this->markTestSkipped('WALLET_TEST_DSN is not set');
        }

        $this->pdo = Connection::connect(
            $dsn,
            getenv('WALLET_TEST_USER') ?: 'wallet',
            getenv('WALLET_TEST_PASSWORD') ?: 'secret',
        );

        $this->resetDatabase();
    }

    private function resetDatabase(): void
    {
        $this->pdo->exec('DROP TABLE IF EXISTS entries, transactions, accounts, migrations CASCADE');

        $migrator = new Migrator($this->pdo, dirname(__DIR__, 2).'/migrations');
        $migrator->migrate();
    }
}
