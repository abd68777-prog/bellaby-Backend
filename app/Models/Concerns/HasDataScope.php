<?php

namespace App\Models\Concerns;

use App\Auth\DataScope;
use App\Models\User;
use Illuminate\Contracts\Database\Eloquent\Builder as BuilderContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * For models of which a user sees a part. Lists call `visibleTo($user)`; a
 * record in the URL is looked up within the scope, so one outside it answers
 * 404 `not_found` like one that does not exist.
 */
trait HasDataScope
{
    /**
     * @param  Builder<static>  $query
     */
    abstract protected function applyDataScope(Builder $query, DataScope $scope): void;

    /**
     * @param  Builder<static>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $this->applyDataScope($query, DataScope::of($user));
    }

    /**
     * @param  mixed  $query
     * @param  mixed  $value
     * @param  ?string  $field
     */
    public function resolveRouteBindingQuery($query, $value, $field = null): BuilderContract
    {
        $query = parent::resolveRouteBindingQuery($query, $value, $field);
        $user = Auth::user();

        if (! $user instanceof User) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(fn (Builder $record) => $this->applyDataScope($record, DataScope::of($user)));
    }
}
