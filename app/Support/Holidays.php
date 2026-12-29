<?php

namespace App\Support;

use App\Models\Holiday;
use Illuminate\Container\Attributes\Scoped;

/**
 * The dates of the official holidays, read once per request or job.
 */
#[Scoped]
class Holidays
{
    /** @var ?array<string, int> */
    private ?array $dates = null;

    /**
     * @param  string  $date  Y-m-d.
     */
    public function has(string $date): bool
    {
        return isset($this->dates()[$date]);
    }

    /**
     * The holidays of a period, both days included.
     *
     * @return list<string>
     */
    public function between(string $from, string $to): array
    {
        return array_values(array_filter(array_keys($this->dates()), fn (string $date): bool => $date >= $from && $date <= $to));
    }

    /**
     * Call after the holidays change.
     */
    public function forget(): void
    {
        $this->dates = null;
    }

    /**
     * @return array<string, int>
     */
    private function dates(): array
    {
        return $this->dates ??= array_flip(Holiday::query()->pluck('date')->all());
    }
}
