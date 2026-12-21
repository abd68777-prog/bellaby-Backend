<?php

namespace Tests\Unit\Support;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_amounts_always_carry_two_decimals(): void
    {
        $this->assertSame('125.50', (string) Money::of('125.5'));
        $this->assertSame('-3.00', (string) Money::of(-3));
        $this->assertSame('"0.10"', json_encode(Money::of('0.10')));
    }

    public function test_arithmetic_is_exact(): void
    {
        $this->assertSame('0.30', (string) Money::of('0.10')->plus(Money::of('0.20')));
        $this->assertSame('-0.10', (string) Money::of('0.10')->minus(Money::of('0.20')));
        $this->assertSame('59.97', (string) Money::of('19.99')->times(3));
    }

    public function test_amounts_compare_by_value(): void
    {
        $this->assertSame(0, Money::of('5')->compareTo(Money::of('5.00')));
        $this->assertSame(-1, Money::of('9.99')->compareTo(Money::of('10.00')));
    }

    public function test_the_chart_value_is_a_number(): void
    {
        $this->assertSame(125.5, Money::of('125.50')->toChartValue());
    }

    #[DataProvider('invalidAmounts')]
    public function test_an_amount_that_would_lose_precision_is_refused(string $amount): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::of($amount);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidAmounts(): array
    {
        return [
            'three decimals' => ['1.005'],
            'scientific notation' => ['1e3'],
            'thousands separator' => ['1,000.00'],
            'empty' => [''],
        ];
    }
}
