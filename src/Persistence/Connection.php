<?php

declare(strict_types=1);

namespace Wallet\Persistence;

use PDO;

final class Connection
{
    /**
     * postgres dsn example: pgsql:host=127.0.0.1;port=5433;dbname=wallet
     */
    public static function connect(string $dsn, string $user, string $password): PDO
    {
        $pdo = new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        return $pdo;
    }

    public static function fromEnv(): PDO
    {
        $dsn = getenv('WALLET_DSN') ?: 'pgsql:host=127.0.0.1;port=5433;dbname=wallet';
        $user = getenv('WALLET_USER') ?: 'wallet';
        $password = getenv('WALLET_PASSWORD') ?: 'secret';

        return self::connect($dsn, $user, $password);
    }
}
