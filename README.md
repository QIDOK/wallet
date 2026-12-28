# wallet

A double-entry ledger in plain PHP. No framework - the interesting
part of money movement is invariants, transactions and locking, and
frameworks do not help with any of those.

## Why double-entry

Every money movement is a set of entries that sums to zero. Money
never appears from nowhere and never disappears - it moves between
accounts, including the system accounts that represent the outside
world. That single invariant makes whole classes of bugs impossible
to write down:

- a transfer that credits the receiver but forgets to debit the sender
  does not balance, so it cannot be posted
- a crash mid-transfer leaves nothing behind, because posting is one
  database transaction
- corrections never edit history, they append reversing entries, so
  the books always explain themselves

The sum of all balances in the system is always zero. Auditing is a
SELECT, not a hope.

## Design decisions

**Integer minor units.** 15250 means 152.50. Floats never enter the
ledger, and parsing user input goes from string to integer cents
without touching a float. Multi-currency postings are rejected -
convert first, then post.

**Ordering prevents deadlocks.** Posting locks the involved accounts
with `SELECT ... FOR UPDATE` in ascending id order. The classic
deadlock - transfer A to B meeting transfer B to A - requires the two
transactions to lock in opposite order, which cannot happen. The
stress test in `bin/stress-transfer.php` hammers exactly this scenario
from parallel processes.

**No negative balances unless stated.** Liability accounts reject
postings that would take them below zero. System accounts
(`system:deposits`, `system:withdrawals`) are created with
`allow_negative`, because they represent the outside world and their
balance is information, not a limit.

**Idempotency keys.** Repeating a posting with the same key returns
the original transaction id instead of double-spending. Unique index
in postgres, race handled by catching the constraint violation.

**Balance invariant is enforced after insert, inside the transaction.**
Entries are written first, then the resulting balance is checked for
every debited account, then commit. The check reads what the
transaction itself wrote, and the row locks mean nobody else can be
mid-transfer on the same accounts.

## Layout

```
src/
  Ledger.php          posting, reversal, balances - the core
  WalletService.php   use-case API: deposit / withdraw / transfer
  Entries.php         balance invariant + pure helpers
  Money.php           integer minor units value object
  Account.php         account entity
  Persistence/        migration runner, connection factory
migrations/           hand-rolled sql migrations, applied in order
bin/
  wallet              cli for operating the ledger
  stress-transfer.php concurrency stress harness
```

## Running it

```bash
docker compose up -d          # postgres on 5433
composer install
php bin/wallet migrate
```

```bash
php bin/wallet account:create user:42 RUB
php bin/wallet deposit user:42 RUB 1499.99 --ref=order-1001 --idem=dep-1001
php bin/wallet balance user:42 RUB
php bin/wallet history user:42 RUB
```

## Tests

```bash
composer test               # unit, no database needed
composer test:integration   # needs postgres, skips cleanly without one
composer stress             # parallel workers, deadlock + conservation check
composer stan               # phpstan
```

Integration tests and the stress harness run in CI against a real
postgres service container, because `FOR UPDATE` semantics are the
whole point and sqlite would prove nothing.
