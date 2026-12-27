<?php

declare(strict_types=1);

use Wallet\EntryData;
use Wallet\Exception\InsufficientFundsException;
use Wallet\Ledger;
use Wallet\Persistence\Connection;
use Wallet\TransactionKind;

require dirname(__DIR__).'/vendor/autoload.php';

[$script, $from, $to, $count, $salt] = $argv;

$pdo = Connection::fromEnv();
$ledger = new Ledger($pdo);

$skipped = 0;

for ($i = 0; $i < (int) $count; $i++) {
    // small random amounts keep the test moving in both directions
    $amount = random_int(1, 100);

    try {
        $ledger->post([
            new EntryData($from, -$amount),
            new EntryData($to, $amount),
        ], TransactionKind::Transfer, idempotencyKey: "stress-{$salt}-{$i}-{$from}");
    } catch (InsufficientFundsException) {
        // the counter-direction transfers have not landed yet, skip this one
        $skipped++;
    }
}

echo "worker {$salt}: skipped {$skipped}\n";
