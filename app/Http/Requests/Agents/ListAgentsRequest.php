<?php

namespace App\Http\Requests\Agents;

use App\Http\Requests\ListRequest;
use App\Models\Agent;
use Illuminate\Database\Eloquent\Builder;

class ListAgentsRequest extends ListRequest
{
    /**
     * @param  Builder<Agent>  $query
     * @return Builder<Agent>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();

        return $this->applySearch($query, ['name', 'contact_name', 'phone'])
            ->when($filters->has('governorate_id'), fn (Builder $query) => $query->whereRelation('governorates', 'governorates.id', $filters['governorate_id']))
            ->when($filters->has('is_active'), fn (Builder $query) => $query->where('is_active', $this->boolean('is_active')));
    }

    protected function sorts(): array
    {
        return ['name' => 'name'];
    }

    protected function defaultSort(): string
    {
        return 'name';
    }

    protected function booleanFilters(): array
    {
        return ['is_active'];
    }

    protected function filters(): array
    {
        return ['governorate_id' => ['integer'], 'is_active' => ['boolean']];
    }
}
