<?php

namespace App\Http\Requests\Stock;

use App\Enums\StockMovementKind;
use App\Enums\StockMovementRefType;
use App\Http\Requests\ListRequest;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class ListMovementsRequest extends ListRequest
{
    /**
     * @param  Builder<StockMovement>  $query
     * @return Builder<StockMovement>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();

        return $this->applyPeriod($query, 'occurred_at')
            ->when($filters->has('item_id'), fn (Builder $query) => $query->whereHas('batch', fn (Builder $batch) => $batch->where('item_id', $filters['item_id'])))
            ->when($filters->has('kind'), fn (Builder $query) => $query->whereIn('kind', $filters['kind']))
            ->where($filters->only(['batch_id', 'ref_type', 'ref_id']));
    }

    protected function sorts(): array
    {
        return ['occurred_at' => 'occurred_at'];
    }

    protected function defaultSort(): string
    {
        return '-occurred_at';
    }

    protected function listFilters(): array
    {
        return ['kind'];
    }

    protected function filters(): array
    {
        return [
            'location_id' => ['integer'],
            'user_id' => ['integer'],
            'item_id' => ['integer'],
            'batch_id' => ['integer'],
            'kind' => ['array'],
            'kind.*' => [Rule::enum(StockMovementKind::class)],
            'ref_type' => [Rule::enum(StockMovementRefType::class)],
            'ref_id' => ['integer'],
        ];
    }
}
