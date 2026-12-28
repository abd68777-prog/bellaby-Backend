<?php

namespace App\Http\Controllers\Users;

use App\Actions\SaveUser;
use App\Auth\PickableUsers;
use App\Http\Controllers\Controller;
use App\Http\Requests\Users\ListUserOptionsRequest;
use App\Http\Requests\Users\ListUsersRequest;
use App\Http\Requests\Users\SaveUserRequest;
use App\Http\Resources\UserOptionResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserController extends Controller
{
    private const int MAX_OPTIONS = 500;

    public function index(ListUsersRequest $request, #[CurrentUser] User $viewer): AnonymousResourceCollection
    {
        $users = $request->applyFilters(User::query()->visibleTo($viewer))
            ->with(['roles', 'governorates', 'manager', 'agent.governorates', 'currentDevice'])
            ->when(in_array('location', $request->validated('include', []), true), fn ($query) => $query->with(['stockLocation', 'agent.location']));

        return UserResource::collection($request->paginate($users));
    }

    public function options(ListUserOptionsRequest $request, #[CurrentUser] User $viewer, PickableUsers $pickableUsers): AnonymousResourceCollection
    {
        $users = $request->applyFilters($pickableUsers->for($viewer, $request->purpose()))
            ->with(['roles', 'governorates'])
            ->orderBy('name')
            ->orderBy('id')
            ->limit(self::MAX_OPTIONS)
            ->get();

        return UserOptionResource::collection($users);
    }

    public function show(User $user, #[CurrentUser] User $viewer): UserResource
    {
        return new UserResource(User::query()->visibleTo($viewer)->findOrFail($user->id)->load(['stockLocation', 'agent.location']));
    }

    public function store(SaveUserRequest $request, SaveUser $saveUser): JsonResponse
    {
        $user = $saveUser->handle(new User, $request->validated());

        return (new UserResource($user->fresh()))->response()->setStatusCode(201);
    }

    public function update(SaveUserRequest $request, User $user, SaveUser $saveUser): UserResource
    {
        return new UserResource($saveUser->handle($user, $request->validated())->fresh());
    }
}
