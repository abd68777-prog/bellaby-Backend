<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mobile\PullSyncRequest;
use App\Models\User;
use App\Support\SyncPull;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

class SyncPullController extends Controller
{
    public function __invoke(PullSyncRequest $request, SyncPull $sync, #[CurrentUser] User $rep): JsonResponse
    {
        return new JsonResponse($sync->for($rep, $request->since()));
    }
}
