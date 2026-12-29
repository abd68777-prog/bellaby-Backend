<?php

namespace App\Http\Requests\Concerns;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A period given by `from` and `to`, or a whole month without either.
 *
 * @mixin FormRequest
 */
trait ReadsPeriod
{
    /**
     * @param  string  $month  Y-m.
     * @return array{?string, ?string} The first and last day, Y-m-d. Null is an open end.
     */
    protected function periodOr(string $month): array
    {
        if (! $this->filled('from') && ! $this->filled('to')) {
            $first = CarbonImmutable::parse("{$month}-01");

            return [$first->toDateString(), $first->endOfMonth()->toDateString()];
        }

        return [$this->string('from')->toString() ?: null, $this->string('to')->toString() ?: null];
    }
}
