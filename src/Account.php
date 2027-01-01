<?php

declare(strict_types=1);

namespace Wallet;

final readonly class Account
{
    public function __construct(
        public string $id,
        public string $code,
        public string $currency,
        public AccountType $type,
        public bool $allowNegative,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            id: $row['id'],
            code: $row['code'],
            currency: $row['currency'],
            type: AccountType::from($row['type']),
            allowNegative: (bool) $row['allow_negative'],
        );
    }
}
