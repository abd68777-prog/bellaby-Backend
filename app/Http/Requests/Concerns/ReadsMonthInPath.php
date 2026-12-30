<?php

namespace App\Http\Requests\Concerns;

/**
 * The same for a `month` that is part of the path. The route takes only one
 * that is written as Y-m.
 */
trait ReadsMonthInPath
{
    use ReadsMonth;

    public function month(): string
    {
        return (string) $this->route('month');
    }
}
