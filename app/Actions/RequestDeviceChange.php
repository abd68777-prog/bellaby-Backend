<?php

namespace App\Actions;

use App\Auth\DeviceTicket;
use App\Enums\DeviceChangeRequestStatus;
use App\Enums\ErrorCode;
use App\Enums\NotificationType;
use App\Exceptions\ApiException;
use App\Http\Resources\DeviceChangeStatusResource;
use App\Models\DeviceChangeRequest;
use App\Models\User;
use App\Notifications\UserNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

final readonly class RequestDeviceChange
{
    /**
     * @throws ApiException When the account has a request that waits for IT.
     */
    public function handle(DeviceTicket $ticket, ?string $note): DeviceChangeRequest
    {
        $user = $ticket->user;

        $changeRequest = DB::transaction(function () use ($ticket, $user, $note): DeviceChangeRequest {
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            $pending = DeviceChangeRequest::query()
                ->where(['user_id' => $user->id, 'status' => DeviceChangeRequestStatus::Pending])
                ->first();

            if ($pending !== null) {
                throw new ApiException(ErrorCode::DeviceChangePending, details: ['request' => (new DeviceChangeStatusResource($pending))->resolve()]);
            }

            return DeviceChangeRequest::query()->create([
                'user_id' => $user->id,
                'device_identifier' => $ticket->deviceIdentifier,
                'device_name' => $ticket->deviceName,
                'app_version' => $ticket->appVersion,
                'old_device_id' => $user->boundDevice()?->id,
                'note' => $note,
                'status' => DeviceChangeRequestStatus::Pending,
            ]);
        });

        Notification::send(
            User::permission('devices.manage')->whereNull('deactivated_at')->get(),
            new UserNotification(NotificationType::DeviceChangeRequested, $user->name, $changeRequest->id),
        );

        return $changeRequest;
    }
}
