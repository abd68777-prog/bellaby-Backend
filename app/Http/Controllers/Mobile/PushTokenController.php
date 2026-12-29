<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mobile\StorePushTokenRequest;
use App\Models\Device;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class PushTokenController extends Controller
{
    public function __invoke(StorePushTokenRequest $request, #[CurrentUser] User $rep): Response
    {
        /** @var PersonalAccessToken $session */
        $session = $rep->currentAccessToken();
        $token = $request->validated('token');

        DB::transaction(function () use ($session, $token): void {
            // A phone handed to someone else must stop receiving the former owner's notifications.
            Device::query()->where('push_token', $token)->whereKeyNot($session->device_id)->update(['push_token' => null]);
            Device::query()->whereKey($session->device_id)->update(['push_token' => $token]);
        });

        return response()->noContent();
    }
}
