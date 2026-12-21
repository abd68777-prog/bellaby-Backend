<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Refuses every way Eloquent has to change or delete a stored record, one by
 * one or in bulk.
 *
 * @template TModel of Model
 *
 * @extends Builder<TModel>
 */
class AppendOnlyBuilder extends Builder
{
    public function update(array $values): never
    {
        $this->refuse();
    }

    public function upsert(array $values, $uniqueBy, $update = null): never
    {
        $this->refuse();
    }

    public function increment($column, $amount = 1, array $extra = []): never
    {
        $this->refuse();
    }

    public function decrement($column, $amount = 1, array $extra = []): never
    {
        $this->refuse();
    }

    public function delete(): never
    {
        $this->refuse();
    }

    public function forceDelete(): never
    {
        $this->refuse();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $values
     */
    public function updateOrInsert(array $attributes, array $values = []): never
    {
        $this->refuse();
    }

    public function truncate(): never
    {
        $this->refuse();
    }

    private function refuse(): never
    {
        throw new LogicException(sprintf('[%s] records are never changed or deleted.', $this->model::class));
    }
}
