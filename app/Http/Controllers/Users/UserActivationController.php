<?php

namespace App\Http\Controllers\Users;

use App\Actions\SetUserActivation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Users\DeactivateUserRequest;
use App\Http\Resources\DeactivationPreviewResource;
use App\Http\Resources\UserResource;
use App\Models\User;

class UserActivationController extends Controller
{
    public function preview(User $user): DeactivationPreviewResource
    {
        return new DeactivationPreviewResource($user);
    }

    public function deactivate(DeactivateUserRequest $request, User $user, SetUserActivation $setUserActivation): UserResource
    {
        return new UserResource($setUserActivation->deactivate($user, $request->validated('reason')));
    }

    public function activate(User $user, SetUserActivation $setUserActivation): UserResource
    {
        return new UserResource($setUserActivation->activate($user));
    }
}
