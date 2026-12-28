<?php

namespace App\Http\Requests\Transfers;

use App\Enums\LocationType;
use App\Enums\TransferStatus;
use App\Http\Requests\ListRequest;
use App\Models\Transfer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class ListTransfersRequest extends ListRequest
{
    /**
     * @param  Builder<Transfer>  $query
     * @return Builder<Transfer>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();
        $term = $this->validated('q');
        $like = '%'.addcslashes((string) $term, '%_\\').'%';

        return $this->applyPeriod($query, 'created_at')
            ->where($filters->only(['status', 'to_location_id']))
            ->when($filters->has('to_location_type'), fn (Builder $query) => $query->whereRelation('toLocation', 'type', $filters['to_location_type']))
            ->when($filters->has('in_transit_over_hours'), fn (Builder $query) => $query
                ->where('status', TransferStatus::InTransit)
                ->where('created_at', '<=', now()->subHours((int) $filters['in_transit_over_hours'])))
            ->when($term !== null, fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereRaw(Transfer::REFERENCE_SQL.' like ?', [$like])
                ->orWhereRelation('toLocation.agent', 'name', 'like', $like)
                ->orWhereRelation('toLocation.user', 'name', 'like', $like)
                ->orWhereRelation('creator', 'name', 'like', $like)));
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
        return [
            'status' => [Rule::enum(TransferStatus::class)],
            'to_location_id' => ['integer'],
            'to_location_type' => [Rule::in([LocationType::Agent->value, LocationType::Rep->value])],
            'in_transit_over_hours' => ['integer', 'min:0', 'max:100000'],
        ];
    }
}
