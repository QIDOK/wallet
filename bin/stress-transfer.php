<?php

declare(strict_types=1);

/**
 * Concurrency stress test: N parallel workers hammer two accounts with
 * transfers in alternating directions. If locking is correct there are
 * no deadlocks and money is conserved - the combined balance of the
 * pair never changes no matter how transfers interleave.
 *
 * Usage: php bin/stress-transfer.php [workers] [transfers-per-worker]
 */

use Wallet\AccountType;
use Wallet\EntryData;
use Wallet\Ledger;
use Wallet\Money;
use Wallet\Persistence\Connection;
use Wallet\TransactionKind;
use Wallet\WalletService;

require dirname(__DIR__).'/vendor/autoload.php';

$workers = (int) ($argv[1] ?? 6);
$perWorker = (int) ($argv[2] ?? 20);

$setupPdo = Connection::fromEnv();
$ledger = new Ledger($setupPdo);
$service = new WalletService($ledger);

$alice = $ledger->createAccount('stress:alice', 'RUB', AccountType::Liability);
$bob = $ledger->createAccount('stress:bob', 'RUB', AccountType::Liability);

$service->deposit($alice, new Money(1_000_000, 'RUB'));

$pairBefore = $ledger->balance($alice->id)->minorUnits + $ledger->balance($bob->id)->minorUnits;

$children = [];

for ($i = 0; $i < $workers; $i++) {
    $direction = $i % 2 === 0 ? [$alice->id, $bob->id] : [$bob->id, $alice->id];

    $cmd = sprintf(
        '%s %s %s %s %d %d',
        escapeshellarg(PHP_BINARY),
        escapeshellarg(__DIR__.'/stress-worker.php'),
        escapeshellarg($direction[0]),
        escapeshellarg($direction[1]),
        $perWorker,
        $i,
    );

    $children[] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $childPipes[] = $pipes;
}

$failed = 0;
$deadlocks = 0;

foreach ($children as $idx => $process) {
    $stdout = stream_get_contents($childPipes[$idx][1]);
    $stderr = stream_get_contents($childPipes[$idx][2]);
    fclose($childPipes[$idx][1]);
    fclose($childPipes[$idx][2]);

    $exitCode = proc_close($process);

    if ($exitCode !== 0) {
        $failed++;
    }

    if (str_contains((string) $stderr, 'deadlock') || str_contains((string) $stdout, 'deadlock')) {
        $deadlocks++;
    }
}

$pairAfter = $ledger->balance($alice->id)->minorUnits + $ledger->balance($bob->id)->minorUnits;

echo "workers: {$workers}, transfers each: {$perWorker}\n";
echo "failed workers: {$failed}, deadlocked: {$deadlocks}\n";
echo "pair balance before: {$pairBefore}, after: {$pairAfter}\n";

if ($failed > 0 || $deadlocks > 0) {
    echo "FAIL: worker errors\n";
    exit(1);
}

if ($pairBefore !== $pairAfter) {
    echo "FAIL: money is not conserved\n";
    exit(1);
}

echo "OK: money conserved, no deadlocks\n";
