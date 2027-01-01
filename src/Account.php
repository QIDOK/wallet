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
            allowNegative: self::parseBool($row['allow_negative']),
        );
    }

    /**
     * pdo_pgsql may hand booleans back as native bool or as 't'/'f'
     * strings depending on version and prepare mode - and a naive
     * (bool) 'f' cast is true, which is exactly the kind of bug that
     * lets an account overdraw. Normalize explicitly.
     */
    private static function parseBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array($value, ['t', 'true', '1', 1], true);
    }
}
