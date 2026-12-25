<?php

declare(strict_types=1);

namespace Wallet;

use InvalidArgumentException;

/**
 * Invariants of a posting, checked before anything touches the database.
 */
final class Entries
{
    /**
     * @param list<EntryData> $entries
     */
    public static function assertBalanced(array $entries): void
    {
        if (count($entries) < 2) {
            throw new InvalidArgumentException('A posting needs at least two entries');
        }

        $sum = 0;

        foreach ($entries as $entry) {
            if ($entry->amountMinor === 0) {
                throw new InvalidArgumentException('Zero amount entries are pointless');
            }

            $sum += $entry->amountMinor;
        }

        if ($sum !== 0) {
            throw new InvalidArgumentException(
                "Entries do not balance: sum is {$sum} minor units, money came from nowhere",
            );
        }
    }

    /**
     * @param list<EntryData> $entries
     *
     * @return list<string> account ids, deduplicated and sorted for lock ordering
     */
    public static function involvedAccounts(array $entries): array
    {
        $ids = array_unique(array_map(
            static fn (EntryData $entry): string => $entry->accountId,
            $entries,
        ));

        sort($ids);

        return array_values($ids);
    }
}
