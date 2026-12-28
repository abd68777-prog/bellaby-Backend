<?php

namespace App\Http\Requests\Batches;

use App\Enums\BatchStatus;
use App\Http\Requests\ListRequest;
use App\Models\Batch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Validation\Rule;

class ListBatchesRequest extends ListRequest
{
    /**
     * @param  Builder<Batch>  $query
     * @return Builder<Batch>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();
        $term = $filters['q'] ?? null;

        // `in_stock=false` asks for those with none, not for every batch.
        $holding = function (Builder $query, QueryBuilder $total, string $filter): void {
            $comparison = $this->boolean($filter) ? '> 0' : '<= 0';
            $query->whereRaw("({$total->toSql()}) {$comparison}", $total->getBindings());
        };

        return $query
            ->when($term !== null, function (Builder $query) use ($term): void {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->where(fn (Builder $any) => $any->where('batches.batch_no', 'like', $like)
                    ->orWhereRelation('item', 'name', 'like', $like));
            })
            ->when($filters->has('item_id'), fn (Builder $query) => $query->where('batches.item_id', $filters['item_id']))
            ->when($filters->has('status'), fn (Builder $query) => $query->where('batches.status', $filters['status']))
            ->when(isset($filters['batch_no']), fn (Builder $query) => $query->where('batches.batch_no', $filters['batch_no']))
            ->when($filters->has('in_warehouse'), fn (Builder $query) => $holding($query, Batch::warehouseOnHand(), 'in_warehouse'))
            ->when($filters->has('in_stock'), fn (Builder $query) => $holding($query, Batch::onHandTotal(), 'in_stock'));
    }

    protected function sorts(): array
    {
        return ['expiry_date' => 'batches.expiry_date', 'created_at' => 'batches.created_at'];
    }

    protected function defaultSort(): string
    {
        return 'expiry_date';
    }

    protected function booleanFilters(): array
    {
        return ['in_warehouse', 'in_stock'];
    }

    protected function filters(): array
    {
        return [
            'item_id' => ['integer'],
            'status' => [Rule::enum(BatchStatus::class)],
            'batch_no' => ['nullable', 'string', 'max:50'],
            'in_warehouse' => ['boolean'],
            'in_stock' => ['boolean'],
        ];
    }
}
