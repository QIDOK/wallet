<?php

declare(strict_types=1);

namespace Wallet\Tests\Integration;

use Wallet\AccountType;
use Wallet\Ledger;
use Wallet\Money;
use Wallet\WalletService;

final class MoneyConservationTest extends IntegrationTestCase
{
    public function test_pair_balance_is_invariant_under_transfers(): void
    {
        $ledger = new Ledger($this->pdo);
        $service = new WalletService($ledger);

        $alice = $ledger->createAccount('user:alice', 'RUB', AccountType::Liability);
        $bob = $ledger->createAccount('user:bob', 'RUB', AccountType::Liability);

        $service->deposit($alice, new Money(100000, 'RUB'));

        $before = $ledger->balance($alice->id)->minorUnits + $ledger->balance($bob->id)->minorUnits;

        for ($i = 0; $i < 50; $i++) {
            $service->transfer($alice, $bob, new Money(random_int(1, 100), 'RUB'));
            $service->transfer($bob, $alice, new Money(random_int(1, 100), 'RUB'));
        }

        $after = $ledger->balance($alice->id)->minorUnits + $ledger->balance($bob->id)->minorUnits;

        self::assertSame($before, $after);
    }
}
