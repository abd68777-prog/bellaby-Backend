<?php

namespace App\Http\Requests\StockCounts;

use App\Enums\StockCountStatus;
use App\Http\Requests\ListRequest;
use App\Models\StockCount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class ListStockCountsRequest extends ListRequest
{
    /**
     * @param  Builder<StockCount>  $query
     * @return Builder<StockCount>
     */
    public function applyFilters(Builder $query): Builder
    {
        return $this->applyPeriod($query, 'created_at')->where($this->safe()->only(['status', 'location_id', 'assigned_to']));
    }

    protected function sorts(): array
    {
        return ['created_at' => 'created_at'];
    }

    protected function defaultSort(): string
    {
        return '-created_at';
    }

    protected function filters(): array
    {
        return ['status' => [Rule::enum(StockCountStatus::class)], 'location_id' => ['integer'], 'assigned_to' => ['integer']];
    }
}
