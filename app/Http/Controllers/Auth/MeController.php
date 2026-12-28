<?php

namespace App\Http\Controllers\Auth;

use App\Enums\SystemRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\MeResource;
use App\Http\Resources\ProfileResource;
use App\Http\Resources\UserRefResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MeController extends Controller
{
    public function show(#[CurrentUser] User $user): MeResource
    {
        return new MeResource($user);
    }

    public function profile(#[CurrentUser] User $user): ProfileResource
    {
        return new ProfileResource($user);
    }

    /**
     * Whom the user may give tasks to: their direct team, whatever their role.
     * The executive may give them to everyone.
     */
    public function assignees(#[CurrentUser] User $user): AnonymousResourceCollection
    {
        $assignees = User::query()
            ->whereNull('deactivated_at')
            ->whereKeyNot($user->id)
            ->unless($user->hasRole(SystemRole::Executive), fn (Builder $query) => $query->where('manager_id', $user->id))
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name']);

        return UserRefResource::collection($assignees);
    }
}
