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
        $this->dates ??= array_flip(Holiday::query()->pluck('date')->all());

        return isset($this->dates[$date]);
    }

    /**
     * Call after the holidays change.
     */
    public function forget(): void
    {
        $this->dates = null;
    }
}
