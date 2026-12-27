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

    public function test_parses_major_units_without_floats(): void
    {
        self::assertSame(149999, Money::ofMajor('1499.99')->minorUnits);
        self::assertSame(100000, Money::ofMajor('1000')->minorUnits);
        self::assertSame(1050, Money::ofMajor('10.5')->minorUnits);
        self::assertSame(1005, Money::ofMajor('10.05')->minorUnits);
    }

    public function test_rejects_bad_major_input(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::ofMajor('10.999');
    }

    public function test_formats_for_humans(): void
    {
        self::assertSame('1499.99 RUB', Money::of(149999)->format());
        self::assertSame('-0.50 RUB', Money::of(-50)->format());
        self::assertSame('0.05 RUB', Money::of(5)->format());
    }
}
