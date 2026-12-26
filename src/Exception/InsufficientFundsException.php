<?php

declare(strict_types=1);

namespace Wallet\Exception;

use RuntimeException;

final class InsufficientFundsException extends RuntimeException
{
    public static function make(string $accountId, int $balance, int $required): self
    {
        return new self(
            "Account {$accountId} has {$balance} minor units, but {$required} is required",
        );
    }
}
