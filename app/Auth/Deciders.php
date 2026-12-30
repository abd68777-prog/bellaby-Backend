<?php

namespace App\Auth;

use App\Models\Delegation;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Whom to tell that something waits for a decision.
 */
final class Deciders
{
    /**
     * Those whose role grants the permission, and whoever stands in for them
     * today.
     *
     * @return Collection<int, User>
     */
    public static function of(string $permission): Collection
    {
        $holders = User::permission($permission)->whereNull('deactivated_at')->get();
        $delegates = User::query()
            ->whereNull('deactivated_at')
            ->whereIn('id', Delegation::query()->current()->whereIn('delegator_id', $holders->modelKeys())->select('delegate_id'))
            ->get();

        return $holders->merge($delegates)->toBase();
    }
}
