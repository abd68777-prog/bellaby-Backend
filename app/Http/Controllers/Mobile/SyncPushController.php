<?php

namespace App\Http\Controllers\Mobile;

use App\Actions\Sync\ProcessSyncPush;
use App\Http\Controllers\Controller;
use App\Http\Requests\Mobile\PushSyncRequest;
use App\Models\Device;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

class SyncPushController extends Controller
{
    public function __invoke(PushSyncRequest $request, ProcessSyncPush $push, #[CurrentUser] User $rep): JsonResponse
    {
        /** @var PersonalAccessToken $session */
        $session = $rep->currentAccessToken();

        return new JsonResponse($push->handle(
            $rep,
            Device::query()->find($session->device_id),
            $request->string('app_version')->toString(),
            $request->integer('device_time_epoch_ms'),
            $request->records(),
        ));
    }
}
