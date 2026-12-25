<?php

declare(strict_types=1);

use Wallet\Persistence\Migration;

return new class implements Migration
{
    public function up(PDO $pdo): void
    {
        $pdo->exec(
            'CREATE TABLE transactions (
                id UUID PRIMARY KEY,
                kind VARCHAR(32) NOT NULL,
                reference VARCHAR(128) NULL,
                idempotency_key VARCHAR(64) NULL,
                reverses_transaction_id UUID NULL REFERENCES transactions (id),
                description VARCHAR(255) NULL,
                created_at BIGINT NOT NULL
            )',
        );

        $pdo->exec('CREATE UNIQUE INDEX transactions_idempotency_key_unique ON transactions (idempotency_key) WHERE idempotency_key IS NOT NULL');

        $pdo->exec(
            'CREATE TABLE entries (
                id BIGSERIAL PRIMARY KEY,
                transaction_id UUID NOT NULL REFERENCES transactions (id),
                account_id UUID NOT NULL REFERENCES accounts (id),
                amount_minor BIGINT NOT NULL,
                created_at BIGINT NOT NULL
            )',
        );

        $pdo->exec('CREATE INDEX entries_account_idx ON entries (account_id)');
        $pdo->exec('CREATE INDEX entries_transaction_idx ON entries (transaction_id)');
    }

    public function down(PDO $pdo): void
    {
        $pdo->exec('DROP TABLE entries');
        $pdo->exec('DROP TABLE transactions');
    }
};
