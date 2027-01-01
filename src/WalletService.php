<?php

declare(strict_types=1);

namespace Wallet;

/**
 * Use-case level API over the raw ledger. Knows about system accounts:
 * money entering or leaving the system always has a counterparty inside
 * the books, otherwise the ledger would not balance.
 */
final class WalletService
{
    public const string DEPOSITS_ACCOUNT = 'system:deposits';
    public const string WITHDRAWALS_ACCOUNT = 'system:withdrawals';

    public function __construct(
        private readonly Ledger $ledger,
    ) {
    }

    /**
     * Money comes in from outside - the system account goes negative,
     * which is fine: it represents "what the outside world owes us".
     */
    public function deposit(Account $account, Money $amount, ?string $reference = null, ?string $idempotencyKey = null): string
    {
        $source = $this->systemAccount(self::DEPOSITS_ACCOUNT, $amount->currency, AccountType::Income);

        return $this->ledger->post([
            new EntryData($source->id, -$amount->minorUnits),
            new EntryData($account->id, $amount->minorUnits),
        ], TransactionKind::Deposit, reference: $reference, idempotencyKey: $idempotencyKey);
    }

    public function withdraw(Account $account, Money $amount, ?string $reference = null, ?string $idempotencyKey = null): string
    {
        $sink = $this->systemAccount(self::WITHDRAWALS_ACCOUNT, $amount->currency, AccountType::Expense);

        return $this->ledger->post([
            new EntryData($account->id, -$amount->minorUnits),
            new EntryData($sink->id, $amount->minorUnits),
        ], TransactionKind::Withdrawal, reference: $reference, idempotencyKey: $idempotencyKey);
    }

    public function transfer(Account $from, Account $to, Money $amount, ?string $reference = null, ?string $idempotencyKey = null): string
    {
        return $this->ledger->post([
            new EntryData($from->id, -$amount->minorUnits),
            new EntryData($to->id, $amount->minorUnits),
        ], TransactionKind::Transfer, reference: $reference, idempotencyKey: $idempotencyKey);
    }

    private function systemAccount(string $code, string $currency, AccountType $type): Account
    {
        $stmt = $this->ledger->findAccount($code, $currency);

        if ($stmt !== null) {
            return $stmt;
        }

        try {
            return $this->ledger->createAccount($code, $currency, $type, allowNegative: true);
        } catch (\Throwable) {
            // lost the race to create it - it exists now, so just load it
            $account = $this->ledger->findAccount($code, $currency);

            if ($account === null) {
                throw new \RuntimeException("System account {$code} in {$currency} is unavailable");
            }

            return $account;
        }
    }

}
