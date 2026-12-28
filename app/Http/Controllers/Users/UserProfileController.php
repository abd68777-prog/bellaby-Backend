<?php

namespace App\Http\Controllers\Users;

use App\Actions\SaveEmploymentContract;
use App\Http\Controllers\Controller;
use App\Http\Requests\Users\SaveEmploymentContractRequest;
use App\Http\Resources\ProfileResource;
use App\Models\AccessLog;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;

/**
 * An employee's page, with their contract for whoever may see it.
 */
class UserProfileController extends Controller
{
    public function show(User $user, #[CurrentUser] User $viewer): ProfileResource
    {
        $contract = $viewer->checkPermissionTo('contracts.manage') ? $user->contract : null;

        // Not the `log-access` middleware: IT opens the page without the contract.
        if ($contract !== null) {
            AccessLog::recordView($viewer, $contract);
        }

        return new ProfileResource($user, $contract);
    }

    public function updateContract(SaveEmploymentContractRequest $request, User $user, SaveEmploymentContract $saveContract): ProfileResource
    {
        return new ProfileResource($user, $saveContract->handle($user, $request->validated()));
    }
}
