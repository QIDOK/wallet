<?php

declare(strict_types=1);

use Wallet\Persistence\Migration;

return new class implements Migration
{
    public function up(PDO $pdo): void
    {
        $pdo->exec(
            'CREATE TABLE accounts (
                id UUID PRIMARY KEY,
                code VARCHAR(128) NOT NULL,
                currency CHAR(3) NOT NULL,
                type VARCHAR(16) NOT NULL,
                allow_negative BOOLEAN NOT NULL DEFAULT FALSE,
                created_at BIGINT NOT NULL
            )',
        );

        $pdo->exec('CREATE UNIQUE INDEX accounts_code_currency_unique ON accounts (code, currency)');
    }

    public function down(PDO $pdo): void
    {
        $pdo->exec('DROP TABLE accounts');
    }
};
