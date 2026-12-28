<?php

namespace App\Http\Requests\Stock;

use App\Http\Requests\ListRequest;
use App\Models\StockReceipt;
use Illuminate\Database\Eloquent\Builder;

class ListStockReceiptsRequest extends ListRequest
{
    /**
     * @param  Builder<StockReceipt>  $query
     * @return Builder<StockReceipt>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();
        $term = $this->validated('q');
        $like = '%'.addcslashes((string) $term, '%_\\').'%';

        return $this->applyPeriod($query, 'received_at')
            ->where($filters->only(['location_id']))
            ->when($filters->has('item_id'), fn (Builder $query) => $query->whereHas('lines.batch', fn (Builder $batch) => $batch->where('item_id', $filters['item_id'])))
            ->when($filters->has('batch_id'), fn (Builder $query) => $query->whereHas('lines', fn (Builder $line) => $line->where('batch_id', $filters['batch_id'])))
            ->when($filters->has('reversed'), fn (Builder $query) => $query->whereNull('reversed_at', not: $this->boolean('reversed')))
            ->when($term !== null, fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereRaw(StockReceipt::REFERENCE_SQL.' like ?', [$like])
                ->orWhereHas('lines.batch', fn (Builder $batch) => $batch->where('batch_no', 'like', $like))));
    }

    protected function sorts(): array
    {
        return ['received_at' => 'received_at'];
    }

    protected function defaultSort(): string
    {
        return '-received_at';
    }

    protected function booleanFilters(): array
    {
        return ['reversed'];
    }

    protected function filters(): array
    {
        return [
            'location_id' => ['integer'],
            'item_id' => ['integer'],
            'batch_id' => ['integer'],
            'reversed' => ['boolean'],
        ];
    }
}
