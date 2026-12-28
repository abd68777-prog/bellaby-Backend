<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\DeviceStatus;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Http\Resources\UserRefResource;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * IT unbinds a lost or broken phone. The next sign-in binds another one.
 */
final readonly class RevokeDevice
{
    /**
     * @throws ApiException When the phone is unbound already.
     */
    public function handle(Device $device, string $reason): Device
    {
        return DB::transaction(function () use ($device, $reason): Device {
            // The account first, as everything that binds a phone does.
            User::query()->whereKey($device->user_id)->lockForUpdate()->first();
            $device = Device::query()->lockForUpdate()->findOrFail($device->id);

            if ($device->isRevoked()) {
                throw new ApiException(ErrorCode::InvalidStatus, details: [
                    'current_status' => DeviceStatus::Revoked,
                    'changed_by' => $this->revokerOf($device),
                    'changed_at' => $device->revoked_at,
                ]);
            }

            $device->revoke($reason);

            return $device;
        });
    }

    private function revokerOf(Device $device): ?UserRefResource
    {
        $user = AuditLog::query()
            ->where(['entity_type' => AuditAction::DeviceRevoke->entity(), 'entity_id' => $device->id, 'action' => AuditAction::DeviceRevoke])
            ->latest('id')
            ->first()
            ?->user;

        return $user === null ? null : new UserRefResource($user);
    }
}
