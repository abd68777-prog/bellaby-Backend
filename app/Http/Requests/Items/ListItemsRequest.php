<?php

namespace App\Http\Requests\Items;

use App\Enums\ItemType;
use App\Enums\Portfolio;
use App\Http\Requests\ListRequest;
use App\Models\Item;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class ListItemsRequest extends ListRequest
{
    /**
     * @param  Builder<Item>  $query
     * @return Builder<Item>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();

        return $this->applySearch($query, ['name', 'sku'])
            ->when($filters->has('type'), fn (Builder $query) => $query->whereIn('type', $filters['type']))
            ->when($filters->has('is_active'), fn (Builder $query) => $query->where('is_active', $this->boolean('is_active')))
            ->when($filters->has('show_on_site'), fn (Builder $query) => $query->where('show_on_site', $this->boolean('show_on_site')))
            ->where($filters->only(['portfolio']));
    }

    protected function sorts(): array
    {
        return ['name' => 'name', 'sku' => 'sku', 'created_at' => 'created_at'];
    }

    protected function defaultSort(): string
    {
        return 'name';
    }

    protected function listFilters(): array
    {
        return ['type'];
    }

    protected function booleanFilters(): array
    {
        return ['is_active', 'show_on_site'];
    }

    protected function filters(): array
    {
        return [
            'type' => ['array'],
            'type.*' => [Rule::enum(ItemType::class)],
            'is_active' => ['boolean'],
            'show_on_site' => ['boolean'],
            'portfolio' => [Rule::enum(Portfolio::class)],
        ];
    }
}
