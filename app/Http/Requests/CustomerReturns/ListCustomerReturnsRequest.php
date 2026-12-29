<?php

namespace App\Http\Requests\CustomerReturns;

use App\Enums\ReturnStatus;
use App\Http\Requests\ListRequest;
use App\Models\CustomerReturn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class ListCustomerReturnsRequest extends ListRequest
{
    /**
     * @param  Builder<CustomerReturn>  $query
     * @return Builder<CustomerReturn>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();

        return $this->applyPeriod($query, 'created_at')
            ->where($filters->only(['status']))
            ->when($filters->has('agent_id'), fn (Builder $query) => $query->whereRelation('line.delivery', 'agent_id', $filters['agent_id']))
            ->when($filters->has('customer_id'), fn (Builder $query) => $query->whereRelation('line.delivery', 'customer_id', $filters['customer_id']));
    }

    /**
     * What waits longest comes first, then the newest.
     */
    protected function sorts(): array
    {
        return [
            'pending_first' => fn (Builder $query) => $query
                ->orderByRaw('CASE WHEN status = ? THEN created_at END IS NULL', [ReturnStatus::Pending->value])
                ->orderByRaw('CASE WHEN status = ? THEN created_at END', [ReturnStatus::Pending->value])
                ->orderByDesc('created_at'),
            'created_at' => 'created_at',
        ];
    }

    protected function defaultSort(): string
    {
        return 'pending_first';
    }

    protected function filters(): array
    {
        return [
            'status' => [Rule::enum(ReturnStatus::class)],
            'agent_id' => ['integer'],
            'customer_id' => ['integer'],
        ];
    }
}
