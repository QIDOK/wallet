<?php

declare(strict_types=1);

namespace Wallet;

use PDO;
use Wallet\Exception\AccountNotFoundException;
use Wallet\Exception\CurrencyMismatchException;
use Wallet\Exception\InsufficientFundsException;

/**
 * The ledger. Every money movement is a balanced posting inside one
 * database transaction, with accounts locked in id order so concurrent
 * transfers cannot deadlock each other.
 */
final class Ledger
{
    public function __construct(
        private readonly PDO $pdo,
    ) {
    }

    public function createAccount(
        string $code,
        string $currency,
        AccountType $type,
        bool $allowNegative = false,
    ): Account {
        $id = $this->uuid();

        $this->pdo
            ->prepare('INSERT INTO accounts (id, code, currency, type, allow_negative, created_at) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$id, $code, $currency, $type->value, $allowNegative ? 'true' : 'false', time()]);

        return new Account($id, $code, $currency, $type, $allowNegative);
    }

    /**
     * Post a balanced set of entries as one transaction.
     *
     * @param list<EntryData> $entries
     *
     * @return string transaction id
     */
    public function post(
        array $entries,
        TransactionKind $kind,
        ?string $reference = null,
        ?string $description = null,
        ?string $idempotencyKey = null,
    ): string {
        Entries::assertBalanced($entries);

        if ($idempotencyKey !== null) {
            $existing = $this->findByIdempotencyKey($idempotencyKey);

            if ($existing !== null) {
                return $existing;
            }
        }

        $this->pdo->beginTransaction();

        try {
            $accounts = $this->lockAccounts(Entries::involvedAccounts($entries));
            $this->assertSameCurrency($accounts);

            $transactionId = $this->uuid();

            $this->pdo
                ->prepare('INSERT INTO transactions (id, kind, reference, idempotency_key, description, created_at) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$transactionId, $kind->value, $reference, $idempotencyKey, $description, time()]);

            $this->insertEntries($transactionId, $entries, $accounts);

            $this->pdo->commit();

            return $transactionId;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();

            if ($idempotencyKey !== null && str_contains($e->getMessage(), 'idempotency_key')) {
                $existing = $this->findByIdempotencyKey($idempotencyKey);

                if ($existing !== null) {
                    return $existing;
                }
            }

            throw $e;
        }
    }

    /**
     * Balance as it was at a point in time. Possible because entries
     * are immutable - history is never edited, only appended to.
     */
    public function balanceAt(string $accountId, int $timestamp): Money
    {
        $account = $this->account($accountId);

        $stmt = $this->pdo->prepare('SELECT COALESCE(SUM(amount_minor), 0) FROM entries WHERE account_id = ? AND created_at <= ?');
        $stmt->execute([$accountId, $timestamp]);

        return new Money((int) $stmt->fetchColumn(), $account->currency);
    }

    public function balance(string $accountId): Money
    {
        $account = $this->account($accountId);

        $stmt = $this->pdo->prepare('SELECT COALESCE(SUM(amount_minor), 0) FROM entries WHERE account_id = ?');
        $stmt->execute([$accountId]);

        return new Money((int) $stmt->fetchColumn(), $account->currency);
    }

    /**
     * Reverse a posting with an equal and opposite one. Corrections
     * never edit history - they append to it.
     */
    public function reverse(string $transactionId, ?string $reason = null): string
    {
        $rows = $this->pdo->prepare('SELECT account_id, amount_minor FROM entries WHERE transaction_id = ?');
        $rows->execute([$transactionId]);

        $originals = $rows->fetchAll(PDO::FETCH_ASSOC);

        if ($originals === []) {
            throw new AccountNotFoundException("Transaction {$transactionId} has no entries");
        }

        $entries = array_map(
            static fn (array $row): EntryData => new EntryData($row['account_id'], -1 * (int) $row['amount_minor']),
            $originals,
        );

        $this->pdo->beginTransaction();

        try {
            $accounts = $this->lockAccounts(Entries::involvedAccounts($entries));
            $this->assertSameCurrency($accounts);

            $reversalId = $this->uuid();

            $this->pdo
                ->prepare('INSERT INTO transactions (id, kind, reference, reverses_transaction_id, description, created_at) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$reversalId, TransactionKind::Reversal->value, null, $transactionId, $reason, time()]);

            $this->insertEntries($reversalId, $entries, $accounts);

            $this->pdo->commit();

            return $reversalId;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();

            throw $e;
        }
    }

    /**
     * @return array{id: string, kind: string, reference: ?string, description: ?string, created_at: int, entries: list<array{account_id: string, amount_minor: int}>}|null
     */
    public function transaction(string $transactionId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM transactions WHERE id = ?');
        $stmt->execute([$transactionId]);
        $transaction = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($transaction === false) {
            return null;
        }

        $entriesStmt = $this->pdo->prepare('SELECT account_id, amount_minor FROM entries WHERE transaction_id = ?');
        $entriesStmt->execute([$transactionId]);

        $transaction['entries'] = array_map(
            static fn (array $row): array => ['account_id' => $row['account_id'], 'amount_minor' => (int) $row['amount_minor']],
            $entriesStmt->fetchAll(PDO::FETCH_ASSOC),
        );

        return $transaction;
    }

    public function findAccount(string $code, string $currency): ?Account
    {
        $stmt = $this->pdo->prepare('SELECT * FROM accounts WHERE code = ? AND currency = ?');
        $stmt->execute([$code, $currency]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);

        return $data === false ? null : Account::fromRow($data);
    }

    public function account(string $accountId): Account
    {
        $stmt = $this->pdo->prepare('SELECT * FROM accounts WHERE id = ?');
        $stmt->execute([$accountId]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($data === false) {
            throw new AccountNotFoundException("Account {$accountId} not found");
        }

        return Account::fromRow($data);
    }

    /**
     * Write the entries and enforce the balance invariant for every
     * debited account. Runs inside the caller's transaction, so the
     * balance check sees what the transaction itself wrote.
     *
     * @param list<EntryData> $entries
     * @param array<string, Account> $accounts
     */
    private function insertEntries(string $transactionId, array $entries, array $accounts): void
    {
        $insertEntry = $this->pdo->prepare(
            'INSERT INTO entries (transaction_id, account_id, amount_minor, created_at) VALUES (?, ?, ?, ?)',
        );

        $deltas = [];

        foreach ($entries as $entry) {
            $insertEntry->execute([$transactionId, $entry->accountId, $entry->amountMinor, time()]);
            $deltas[$entry->accountId] = ($deltas[$entry->accountId] ?? 0) + $entry->amountMinor;
        }

        foreach ($deltas as $accountId => $delta) {
            if ($delta < 0) {
                $this->assertFundsAvailable($accounts[$accountId], $delta);
            }
        }
    }

    /**
     * Entries are already inserted when this runs, so a negative
     * resulting balance means the account went into overdraft.
     */
    private function assertFundsAvailable(Account $account, int $delta): void
    {
        if ($account->allowNegative) {
            return;
        }

        $stmt = $this->pdo->prepare('SELECT COALESCE(SUM(amount_minor), 0) FROM entries WHERE account_id = ?');
        $stmt->execute([$account->id]);
        $balance = (int) $stmt->fetchColumn();

        if ($balance < 0) {
            throw InsufficientFundsException::make($account->id, $balance - $delta, -$delta);
        }
    }

    /**
     * Lock accounts in id order. Ordering is what prevents the classic
     * deadlock where transfer A->B and transfer B->A lock in opposite
     * order and wait on each other forever.
     *
     * @param list<string> $ids
     *
     * @return array<string, Account>
     */
    private function lockAccounts(array $ids): array
    {
        $accounts = [];

        foreach ($ids as $id) {
            $stmt = $this->pdo->prepare('SELECT * FROM accounts WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $data = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($data === false) {
                throw new AccountNotFoundException("Account {$id} not found");
            }

            $accounts[$id] = Account::fromRow($data);
        }

        return $accounts;
    }

    /**
     * @param array<string, Account> $accounts
     */
    private function assertSameCurrency(array $accounts): void
    {
        $currencies = array_unique(array_map(
            static fn (Account $account): string => $account->currency,
            $accounts,
        ));

        if (count($currencies) > 1) {
            throw new CurrencyMismatchException(
                'Multi-currency postings are not supported, convert first: '.implode(', ', $currencies),
            );
        }
    }

    private function findByIdempotencyKey(string $key): ?string
    {
        $stmt = $this->pdo->prepare('SELECT id FROM transactions WHERE idempotency_key = ?');
        $stmt->execute([$key]);

        $id = $stmt->fetchColumn();

        return $id === false ? null : (string) $id;
    }

    private function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
