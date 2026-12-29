<?php

namespace App\Support;

use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Pages that hold fewer rows than they could, to keep together what belongs
 * together. Their number does not follow from the total.
 *
 * @template TKey of array-key
 * @template TValue
 *
 * @extends LengthAwarePaginator<TKey, TValue>
 */
final class UnevenPaginator extends LengthAwarePaginator
{
    /**
     * @param  iterable<TKey, TValue>  $items  Of the current page.
     * @param  int  $pages  How many there are.
     */
    public function __construct(iterable $items, int $total, int $perPage, int $currentPage, int $pages)
    {
        parent::__construct($items, $total, $perPage, $currentPage, ['path' => self::resolveCurrentPath()]);

        $this->lastPage = max($pages, 1);
    }
}
