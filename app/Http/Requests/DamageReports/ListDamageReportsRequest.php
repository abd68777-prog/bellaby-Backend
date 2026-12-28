<?php

namespace App\Http\Requests\DamageReports;

use App\Enums\LocationType;
use App\Enums\ReturnStatus;
use App\Http\Requests\ListRequest;
use App\Models\DamageReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class ListDamageReportsRequest extends ListRequest
{
    /**
     * @param  Builder<DamageReport>  $query
     * @return Builder<DamageReport>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();

        return $this->applyPeriod($query, 'created_at')
            ->where($filters->only(['status', 'location_id']))
            ->when($filters->has('location_type'), fn (Builder $query) => $query->whereRelation('location', 'type', $filters['location_type']));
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
            'location_id' => ['integer'],
            'location_type' => [Rule::in([LocationType::Warehouse->value, LocationType::Agent->value])],
        ];
    }
}
