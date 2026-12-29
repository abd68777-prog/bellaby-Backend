<?php

namespace App\Http\Requests\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The contract's `bbox`, the frame of a map: `minLng,minLat,maxLng,maxLat`.
 */
trait FiltersByFrame
{
    private function frame(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $sides = explode(',', (string) $value);

            if (count($sides) !== 4 || array_filter($sides, is_numeric(...)) !== $sides
                || (float) $sides[0] > (float) $sides[2] || (float) $sides[1] > (float) $sides[3]) {
                $fail('validation.regex')->translate();
            }
        };
    }

    /**
     * Keeps the rows whose location is inside the validated frame.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    private function withinFrame(Builder $query, string $bbox, string $lngColumn, string $latColumn): void
    {
        [$west, $south, $east, $north] = array_map(floatval(...), explode(',', $bbox));

        $query->whereBetween($lngColumn, [$west, $east])->whereBetween($latColumn, [$south, $north]);
    }
}
