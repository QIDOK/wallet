<?php

declare(strict_types=1);

namespace Wallet\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Wallet\Money;

final class MoneyTest extends TestCase
{
    public function test_arithmetic_stays_in_minor_units(): void
    {
        $sum = Money::of(15250)->plus(Money::of(250));

        self::assertSame(15500, $sum->minorUnits);
    }

    public function test_negation_flips_sign(): void
    {
        self::assertSame(-100, Money::of(100)->negate()->minorUnits);
    }

    public function test_mixed_currencies_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::of(100, 'RUB')->plus(Money::of(100, 'USD'));
    }

    public function test_bad_currency_code_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Money(100, 'rub');
    }
}
