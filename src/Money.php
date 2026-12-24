<?php

declare(strict_types=1);

namespace Wallet;

use InvalidArgumentException;

/**
 * Money as integer minor units. Floats never enter the ledger:
 * 15250 means 152.50 in whatever currency the amount is denominated.
 */
final readonly class Money
{
    public function __construct(
        public int $minorUnits,
        public string $currency,
    ) {
        if (! preg_match('/^[A-Z]{3}$/', $currency)) {
            throw new InvalidArgumentException("Bad currency code: {$currency}");
        }
    }

    public static function of(int $minorUnits, string $currency = 'RUB'): self
    {
        return new self($minorUnits, $currency);
    }

    public function negate(): self
    {
        return new self(-$this->minorUnits, $this->currency);
    }

    public function isNegative(): bool
    {
        return $this->minorUnits < 0;
    }

    public function isZero(): bool
    {
        return $this->minorUnits === 0;
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new InvalidArgumentException(
                "Currency mismatch: {$this->currency} vs {$other->currency}",
            );
        }
    }

    public function plus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->minorUnits + $other->minorUnits, $this->currency);
    }

    public function minus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->minorUnits - $other->minorUnits, $this->currency);
    }
}
