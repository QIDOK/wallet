<?php

declare(strict_types=1);

namespace Wallet;

/**
 * One leg of a posting: positive amount credits the account,
 * negative debits it. All legs of one posting must sum to zero -
 * money never appears from nowhere.
 */
final readonly class EntryData
{
    public function __construct(
        public string $accountId,
        public int $amountMinor,
    ) {
    }
}
