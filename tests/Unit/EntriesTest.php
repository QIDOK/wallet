<?php

declare(strict_types=1);

namespace Wallet\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Wallet\Entries;
use Wallet\EntryData;

final class EntriesTest extends TestCase
{
    public function test_balanced_posting_passes(): void
    {
        Entries::assertBalanced([
            new EntryData('a', -1000),
            new EntryData('b', 1000),
        ]);

        $this->addToAssertionCount(1);
    }

    public function test_unbalanced_posting_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/money came from nowhere/');

        Entries::assertBalanced([
            new EntryData('a', -1000),
            new EntryData('b', 900),
        ]);
    }

    public function test_single_entry_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Entries::assertBalanced([new EntryData('a', 1000)]);
    }

    public function test_zero_amount_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Entries::assertBalanced([
            new EntryData('a', 0),
            new EntryData('b', 0),
        ]);
    }

    public function test_involved_accounts_are_sorted_for_locking(): void
    {
        $ids = Entries::involvedAccounts([
            new EntryData('c-account', -500),
            new EntryData('a-account', 300),
            new EntryData('a-account', 200),
        ]);

        self::assertSame(['a-account', 'c-account'], $ids);
    }

    public function test_multi_leg_posting_balances(): void
    {
        Entries::assertBalanced([
            new EntryData('user', -1000),
            new EntryData('merchant', 950),
            new EntryData('fees', 50),
        ]);

        $this->addToAssertionCount(1);
    }
}
