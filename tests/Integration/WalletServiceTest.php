<?php

declare(strict_types=1);

namespace Wallet\Tests\Integration;

use Wallet\AccountType;
use Wallet\Exception\InsufficientFundsException;
use Wallet\Ledger;
use Wallet\Money;
use Wallet\WalletService;

final class WalletServiceTest extends IntegrationTestCase
{
    public function test_deposit_then_withdraw(): void
    {
        $ledger = new Ledger($this->pdo);
        $service = new WalletService($ledger);
        $account = $ledger->createAccount('user:1', 'RUB', AccountType::Liability);

        $service->deposit($account, new Money(50000, 'RUB'), reference: 'dep-1');
        $service->withdraw($account, new Money(20000, 'RUB'), reference: 'wd-1');

        self::assertSame(30000, $ledger->balance($account->id)->minorUnits);
    }

    public function test_transfer_between_users(): void
    {
        $ledger = new Ledger($this->pdo);
        $service = new WalletService($ledger);
        $alice = $ledger->createAccount('user:alice', 'RUB', AccountType::Liability);
        $bob = $ledger->createAccount('user:bob', 'RUB', AccountType::Liability);

        $service->deposit($alice, new Money(10000, 'RUB'));
        $service->transfer($alice, $bob, new Money(4000, 'RUB'), reference: 'gift');

        self::assertSame(6000, $ledger->balance($alice->id)->minorUnits);
        self::assertSame(4000, $ledger->balance($bob->id)->minorUnits);
    }

    public function test_overdraft_is_rejected(): void
    {
        $ledger = new Ledger($this->pdo);
        $service = new WalletService($ledger);
        $account = $ledger->createAccount('user:1', 'RUB', AccountType::Liability);

        $service->deposit($account, new Money(5000, 'RUB'));

        $this->expectException(InsufficientFundsException::class);

        $service->withdraw($account, new Money(5001, 'RUB'));
    }

    public function test_deposit_idempotency(): void
    {
        $ledger = new Ledger($this->pdo);
        $service = new WalletService($ledger);
        $account = $ledger->createAccount('user:1', 'RUB', AccountType::Liability);

        $first = $service->deposit($account, new Money(5000, 'RUB'), idempotencyKey: 'dep-42');
        $second = $service->deposit($account, new Money(5000, 'RUB'), idempotencyKey: 'dep-42');

        self::assertSame($first, $second);
        self::assertSame(5000, $ledger->balance($account->id)->minorUnits);
    }

    public function test_system_accounts_carry_the_counterparty(): void
    {
        $ledger = new Ledger($this->pdo);
        $service = new WalletService($ledger);
        $account = $ledger->createAccount('user:1', 'RUB', AccountType::Liability);

        $service->deposit($account, new Money(70000, 'RUB'));

        $deposits = $ledger->findAccount(WalletService::DEPOSITS_ACCOUNT, 'RUB');
        self::assertNotNull($deposits);
        self::assertSame(-70000, $ledger->balance($deposits->id)->minorUnits);
    }
}
