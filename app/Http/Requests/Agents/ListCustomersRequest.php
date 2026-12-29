<?php

namespace App\Http\Requests\Agents;

use App\Http\Requests\ListRequest;
use App\Models\Customer;
use App\Support\ArabicName;
use App\Support\BusinessCalendar;
use Illuminate\Database\Eloquent\Builder;

class ListCustomersRequest extends ListRequest
{
    /**
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();
        $calendar = app(BusinessCalendar::class);
        $term = $this->validated('q');
        $like = fn (string $text): string => '%'.addcslashes($text, '%_\\').'%';

        return $query
            // Also without hamza and diacritics, however the name was written.
            ->when($term !== null, fn (Builder $query) => $query->where(fn (Builder $any) => $any
                ->where('name', 'like', $like($term))
                ->orWhere('phone', 'like', $like($term))
                ->orWhere('normalized_name', 'like', $like(ArabicName::normalize($term)))))
            ->when($filters->has('governorate_id'), fn (Builder $query) => $query->where('governorate_id', $filters['governorate_id']))
            ->when($filters->has('agent_id'), fn (Builder $query) => $query->where('agent_id', $filters['agent_id']))
            ->when($filters->has('linked'), fn (Builder $query) => $this->boolean('linked') ? $query->whereNotNull('visit_point_id') : $query->whereNull('visit_point_id'))
            ->when($filters->has('created_from'), fn (Builder $query) => $query->where('created_at', '>=', $calendar->startOfDay($filters['created_from'])))
            ->when($filters->has('created_to'), fn (Builder $query) => $query->where('created_at', '<', $calendar->endOfDay($filters['created_to'])));
    }

    protected function sorts(): array
    {
        return ['name' => 'name', 'created_at' => 'created_at', 'last_delivery_at' => 'last_delivery_at'];
    }

    protected function defaultSort(): string
    {
        return 'name';
    }

    protected function booleanFilters(): array
    {
        return ['linked'];
    }

    protected function filters(): array
    {
        return [
            'governorate_id' => ['integer'],
            'agent_id' => ['integer'],
            'linked' => ['boolean'],
            'created_from' => ['date_format:Y-m-d'],
            'created_to' => ['date_format:Y-m-d'],
        ];
    }
}
