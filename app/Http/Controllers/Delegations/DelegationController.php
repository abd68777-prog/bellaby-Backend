<?php

namespace App\Http\Controllers\Delegations;

use App\Actions\SaveDelegation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Delegations\ListDelegationsRequest;
use App\Http\Requests\Delegations\StoreDelegationRequest;
use App\Http\Resources\DelegationResource;
use App\Http\Resources\PermissionResource;
use App\Models\Delegation;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DelegationController extends Controller
{
    public function index(ListDelegationsRequest $request): AnonymousResourceCollection
    {
        return DelegationResource::collection($request->paginate(Delegation::query()->with(['delegator', 'delegate'])));
    }

    public function store(StoreDelegationRequest $request, #[CurrentUser] User $user, SaveDelegation $saveDelegation): JsonResponse
    {
        $delegation = $saveDelegation->create(
            $user,
            $request->integer('delegate_id'),
            $request->validated('from'),
            $request->validated('to'),
        );

        return (new DelegationResource($delegation))->response()->setStatusCode(201);
    }

    public function end(Delegation $delegation, SaveDelegation $saveDelegation): DelegationResource
    {
        return new DelegationResource($saveDelegation->end($delegation));
    }

    /**
     * What a delegation passes on and what it keeps back.
     */
    public function scope(): JsonResponse
    {
        [$included, $excluded] = Permission::query()->orderBy('name')->get()
            ->partition(fn (Permission $permission): bool => $permission->is_delegable);

        return new JsonResponse(['data' => [
            'included' => PermissionResource::collection($included->values()),
            'excluded' => PermissionResource::collection($excluded->values()),
        ]]);
    }
}
