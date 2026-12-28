<?php

namespace App\Http\Controllers\Roles;

use App\Actions\SaveRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Roles\SaveRoleRequest;
use App\Http\Resources\RoleResource;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class RoleController extends Controller
{
    /**
     * The system roles first, in the contract's order.
     */
    public function index(): AnonymousResourceCollection
    {
        $roles = Role::query()->with('permissions')->withCount('users')->orderByDesc('is_system')->orderBy('id')->get();

        return RoleResource::collection($roles);
    }

    public function store(SaveRoleRequest $request, SaveRole $saveRole): JsonResponse
    {
        return (new RoleResource($saveRole->create($request->validated())))->response()->setStatusCode(201);
    }

    public function update(SaveRoleRequest $request, Role $role, SaveRole $saveRole): RoleResource
    {
        return new RoleResource($saveRole->update($role, $request->validated()));
    }

    public function destroy(Role $role, SaveRole $saveRole): Response
    {
        $saveRole->delete($role);

        return response()->noContent();
    }
}
