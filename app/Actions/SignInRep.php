<?php

namespace App\Actions;

use App\Auth\DeviceTicket;
use App\Auth\RepAccess;
use App\Enums\AuditAction;
use App\Enums\DeviceChangeRequestStatus;
use App\Enums\ErrorCode;
use App\Enums\SecurityEventKind;
use App\Exceptions\ApiException;
use App\Models\Device;
use App\Models\DeviceChangeRequest;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Opens a session for a representative who proved the phone number is theirs.
 */
final readonly class SignInRep
{
    public function __construct(
        private RepAccess $repAccess,
        private RecordSecurityEvent $recordSecurityEvent,
    ) {}

    /**
     * @return array{token: string, device_bound_now: bool}
     *
     * @throws ApiException When the account or the phone may not enter.
     */
    public function handle(User $user, string $deviceIdentifier, ?string $deviceName, string $appVersion): array
    {
        $denial = $this->repAccess->denialFor($user, $deviceIdentifier);

        if ($denial !== null) {
            throw new ApiException($denial, details: ['device_token' => null, 'change_request_status' => null]);
        }

        // From here on the representative is the one who acts, for the audit log.
        Auth::shouldUse('rep');
        Auth::setUser($user);

        $session = DB::transaction(function () use ($user, $deviceIdentifier, $deviceName, $appVersion): ?array {
            // The lock keeps two first sign-ins from binding a phone each.
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            $device = $user->boundDevice();
            $isFirst = $device === null;

            if ($isFirst) {
                $device = Device::query()->create([
                    'user_id' => $user->id,
                    'identifier' => $deviceIdentifier,
                    'name' => $deviceName,
                    'app_version' => $appVersion,
                    'bound_at' => now(),
                ]);
                $device->recordAudit(AuditAction::DeviceBind, after: $device->auditSnapshot());
            } elseif ($device->identifier !== $deviceIdentifier) {
                return null;
            } else {
                $device->update(['name' => $deviceName ?? $device->name, 'app_version' => $appVersion]);
            }

            // An approved change must not open a second session later.
            DeviceChangeRequest::query()
                ->where(['user_id' => $user->id, 'status' => DeviceChangeRequestStatus::Approved])
                ->whereNull('session_issued_at')
                ->update(['session_issued_at' => now()]);

            return ['token' => $device->issueToken()->plainTextToken, 'device_bound_now' => $isFirst];
        });

        if ($session === null) {
            $this->refuseDevice($user, $deviceIdentifier, $deviceName, $appVersion);
        }

        return $session;
    }

    private function refuseDevice(User $user, string $deviceIdentifier, ?string $deviceName, string $appVersion): never
    {
        $this->recordSecurityEvent->handle(SecurityEventKind::UnboundDevice, phone: $user->phone, deviceIdentifier: $deviceIdentifier);

        $status = DeviceChangeRequest::query()
            ->where(['user_id' => $user->id, 'device_identifier' => $deviceIdentifier])
            ->latest('id')
            ->first()
            ?->status;

        throw new ApiException(ErrorCode::DeviceNotAuthorized, details: [
            'device_token' => DeviceTicket::issue($user, $deviceIdentifier, $deviceName, $appVersion),
            // An approved one is over: the phone was bound and replaced since.
            'change_request_status' => $status === DeviceChangeRequestStatus::Approved ? null : $status?->value,
        ]);
    }
}
