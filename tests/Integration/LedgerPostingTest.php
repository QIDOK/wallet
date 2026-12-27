<?php

declare(strict_types=1);

namespace Wallet\Tests\Integration;

use Wallet\AccountType;
use Wallet\Entries;
use Wallet\EntryData;
use Wallet\Exception\CurrencyMismatchException;
use Wallet\Exception\InsufficientFundsException;
use Wallet\Ledger;
use Wallet\TransactionKind;

final class LedgerPostingTest extends IntegrationTestCase
{
    public function test_transfer_moves_money_between_accounts(): void
    {
        $ledger = new Ledger($this->pdo);

        $source = $ledger->createAccount('system:deposits', 'RUB', AccountType::Income, allowNegative: true);
        $user = $ledger->createAccount('user:42', 'RUB', AccountType::Liability);

        $ledger->post([
            new EntryData($source->id, -10000),
            new EntryData($user->id, 10000),
        ], TransactionKind::Deposit, reference: 'dep-1');

        self::assertSame(10000, $ledger->balance($user->id)->minorUnits);
        self::assertSame(-10000, $ledger->balance($source->id)->minorUnits);
    }

    public function test_user_cannot_spend_more_than_balance(): void
    {
        $ledger = new Ledger($this->pdo);

        $source = $ledger->createAccount('system:deposits', 'RUB', AccountType::Income, allowNegative: true);
        $user = $ledger->createAccount('user:42', 'RUB', AccountType::Liability);

        $ledger->post([
            new EntryData($source->id, -10000),
            new EntryData($user->id, 10000),
        ], TransactionKind::Deposit);

        $this->expectException(InsufficientFundsException::class);

        $ledger->post([
            new EntryData($user->id, -10001),
            new EntryData($source->id, 10001),
        ], TransactionKind::Withdrawal);
    }

    public function test_failed_posting_leaves_no_trace(): void
    {
        $ledger = new Ledger($this->pdo);

        $user = $ledger->createAccount('user:42', 'RUB', AccountType::Liability);
        $other = $ledger->createAccount('user:43', 'RUB', AccountType::Liability);

        try {
            $ledger->post([
                new EntryData($user->id, -5000),
                new EntryData($other->id, 5000),
            ], TransactionKind::Transfer);
        } catch (InsufficientFundsException) {
            // expected
        }

        $count = $this->pdo->query('SELECT COUNT(*) FROM entries')->fetchColumn();
        self::assertSame(0, (int) $count);
    }

    public function test_idempotency_key_returns_same_transaction(): void
    {
        $ledger = new Ledger($this->pdo);

        $source = $ledger->createAccount('system:deposits', 'RUB', AccountType::Income, allowNegative: true);
        $user = $ledger->createAccount('user:42', 'RUB', AccountType::Liability);

        $first = $ledger->post([
            new EntryData($source->id, -10000),
            new EntryData($user->id, 10000),
        ], TransactionKind::Deposit, idempotencyKey: 'dep-1001');

        $second = $ledger->post([
            new EntryData($source->id, -10000),
            new EntryData($user->id, 10000),
        ], TransactionKind::Deposit, idempotencyKey: 'dep-1001');

        self::assertSame($first, $second);
        self::assertSame(10000, $ledger->balance($user->id)->minorUnits);
    }

    public function test_multi_currency_posting_is_rejected(): void
    {
        $ledger = new Ledger($this->pdo);

        $rub = $ledger->createAccount('user:rub', 'RUB', AccountType::Liability, allowNegative: true);
        $usd = $ledger->createAccount('user:usd', 'USD', AccountType::Liability, allowNegative: true);

        $this->expectException(CurrencyMismatchException::class);

        $ledger->post([
            new EntryData($rub->id, -1000),
            new EntryData($usd->id, 1000),
        ], TransactionKind::Transfer);
    }

    public function test_reversal_restores_balances(): void
    {
        $ledger = new Ledger($this->pdo);

        $source = $ledger->createAccount('system:deposits', 'RUB', AccountType::Income, allowNegative: true);
        $user = $ledger->createAccount('user:42', 'RUB', AccountType::Liability);

        $transactionId = $ledger->post([
            new EntryData($source->id, -10000),
            new EntryData($user->id, 10000),
        ], TransactionKind::Deposit);

        $ledger->reverse($transactionId, 'duplicate deposit');

        self::assertSame(0, $ledger->balance($user->id)->minorUnits);
        self::assertSame(0, $ledger->balance($source->id)->minorUnits);
    }

    public function test_multi_leg_posting_splits_correctly(): void
    {
        $ledger = new Ledger($this->pdo);

        $user = $ledger->createAccount('user:42', 'RUB', AccountType::Liability, allowNegative: true);
        $merchant = $ledger->createAccount('merchant:7', 'RUB', AccountType::Liability);
        $fees = $ledger->createAccount('system:fees', 'RUB', AccountType::Income);

        $ledger->post([
            new EntryData($user->id, -10000),
            new EntryData($merchant->id, 9500),
            new EntryData($fees->id, 500),
        ], TransactionKind::Transfer, reference: 'order-1001');

        self::assertSame(-10000, $ledger->balance($user->id)->minorUnits);
        self::assertSame(9500, $ledger->balance($merchant->id)->minorUnits);
        self::assertSame(500, $ledger->balance($fees->id)->minorUnits);
    }
}
