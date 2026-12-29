<?php

namespace App\Support;

use InvalidArgumentException;
use JsonSerializable;
use Stringable;

/**
 * An exact dollar amount, sent as a two-decimal string ("125.50"). Columns are
 * decimal(n, 2) with the `decimal:2` cast; floats are refused on purpose.
 */
final readonly class Money implements JsonSerializable, Stringable
{
    /**
     * @param  numeric-string  $amount
     */
    private function __construct(private string $amount) {}

    public static function of(string|int $amount): self
    {
        $amount = (string) $amount;

        if (preg_match('/^-?\d+(\.\d{1,2})?$/', $amount) !== 1 || ! is_numeric($amount)) {
            throw new InvalidArgumentException("[{$amount}] is not an amount with at most two decimals.");
        }

        return new self(bcadd($amount, '0', 2));
    }

    /**
     * @param  array<array-key, self>  $amounts
     */
    public static function sum(array $amounts): self
    {
        return array_reduce($amounts, fn (self $total, self $amount): self => $total->plus($amount), self::of(0));
    }

    public function plus(self $other): self
    {
        return new self(bcadd($this->amount, $other->amount, 2));
    }

    public function minus(self $other): self
    {
        return new self(bcsub($this->amount, $other->amount, 2));
    }

    public function times(int $quantity): self
    {
        return new self(bcmul($this->amount, (string) $quantity, 2));
    }

    /**
     * @return int<-1, 1>
     */
    public function compareTo(self $other): int
    {
        return bccomp($this->amount, $other->amount, 2);
    }

    /**
     * The numeric twin sent in `*_value` fields, for charts only.
     */
    public function toChartValue(): float
    {
        return (float) $this->amount;
    }

    public function jsonSerialize(): string
    {
        return $this->amount;
    }

    public function __toString(): string
    {
        return $this->amount;
    }
}
