<?php

namespace App\Http\Requests\Disputes;

use App\Enums\DisputeStatus;
use App\Http\Requests\ListRequest;
use App\Models\Dispute;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class ListDisputesRequest extends ListRequest
{
    /**
     * Any of the seven stages.
     */
    private const string IN_PROGRESS = 'IN_PROGRESS';

    /**
     * @param  Builder<Dispute>  $query
     * @return Builder<Dispute>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();

        return $query
            ->when($filters->has('customer_id'), fn (Builder $query) => $query->where('customer_id', $filters['customer_id']))
            ->when($filters->has('delivery_id'), fn (Builder $query) => $query->where('delivery_id', $filters['delivery_id']))
            ->when($filters->has('status'), fn (Builder $query) => $query->whereIn('status', $this->statuses($filters['status'])))
            ->when($this->validated('q') !== null, fn (Builder $query) => $query->where(fn (Builder $either) => $this
                ->applySearch($either, ['title'])
                ->orWhereHas('customer', fn (Builder $customer) => $this->applySearch($customer, ['name']))));
    }

    protected function sorts(): array
    {
        return ['created_at' => 'created_at'];
    }

    protected function defaultSort(): string
    {
        return '-created_at';
    }

    protected function listFilters(): array
    {
        return ['status'];
    }

    protected function filters(): array
    {
        return [
            'status' => ['array'],
            'status.*' => [Rule::in([self::IN_PROGRESS, ...array_column(DisputeStatus::cases(), 'value')])],
            'customer_id' => ['integer'],
            'delivery_id' => ['integer'],
        ];
    }

    /**
     * @param  list<string>  $statuses
     * @return list<string>
     */
    private function statuses(array $statuses): array
    {
        return in_array(self::IN_PROGRESS, $statuses, true)
            ? [...$statuses, ...array_column(DisputeStatus::inProgress(), 'value')]
            : $statuses;
    }
}
