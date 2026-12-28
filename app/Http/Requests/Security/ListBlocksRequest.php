<?php

namespace App\Http\Requests\Security;

use App\Http\Requests\ListRequest;
use App\Models\Block;
use Illuminate\Database\Eloquent\Builder;

class ListBlocksRequest extends ListRequest
{
    /**
     * @param  Builder<Block>  $query
     * @return Builder<Block>
     */
    public function applyFilters(Builder $query): Builder
    {
        return $query->when(
            $this->safe()->has('active'),
            fn (Builder $query) => $query->whereNull('lifted_at', not: ! $this->boolean('active')),
        );
    }

    protected function sorts(): array
    {
        return ['created_at' => 'created_at'];
    }

    protected function defaultSort(): string
    {
        return '-created_at';
    }

    protected function booleanFilters(): array
    {
        return ['active'];
    }

    protected function filters(): array
    {
        return ['active' => ['boolean']];
    }
}
