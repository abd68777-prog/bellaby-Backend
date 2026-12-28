<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\BlockType;
use App\Enums\DeviceChangeRequestStatus;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Models\Block;
use App\Models\Device;
use App\Models\DeviceChangeRequest;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * IT's answer to a representative who wants to work on another phone.
 */
final readonly class DecideDeviceChange
{
    /**
     * @throws ApiException When the request is decided already, or the phone may not be bound.
     */
    public function handle(DeviceChangeRequest $changeRequest, DeviceChangeRequestStatus $decision, ?string $reason, User $decidedBy): DeviceChangeRequest
    {
        return DB::transaction(function () use ($changeRequest, $decision, $reason, $decidedBy): DeviceChangeRequest {
            // The account first, as everything that binds a phone does.
            $user = User::query()->lockForUpdate()->findOrFail($changeRequest->user_id);
            $changeRequest = DeviceChangeRequest::query()->lockForUpdate()->findOrFail($changeRequest->id);

            if ($changeRequest->status !== DeviceChangeRequestStatus::Pending) {
                throw new ApiException(ErrorCode::InvalidStatus);
            }

            $isApproved = $decision === DeviceChangeRequestStatus::Approved;

            if ($isApproved) {
                $this->ensureMayBeBound($user, $changeRequest);
            }

            $boundDevice = $user->boundDevice();
            // Its old phone was unbound by hand, and a sign-in bound this one.
            $isBoundAlready = $boundDevice?->identifier === $changeRequest->device_identifier;

            $changeRequest->audited(AuditAction::DeviceChangeRequestDecide, fn () => $changeRequest->forceFill([
                'status' => $decision,
                'reason' => $reason,
                'decided_by' => $decidedBy->id,
                'decided_at' => now(),
                'old_device_id' => $isBoundAlready ? null : $boundDevice?->id,
                'session_issued_at' => $isApproved && $isBoundAlready && $this->hasSession($boundDevice) ? now() : null,
            ])->save());

            if ($isApproved && ! $isBoundAlready) {
                $boundDevice?->revoke('تغيير الجهاز');
                $this->bind($changeRequest, $decidedBy);
            }

            return $changeRequest;
        });
    }

    private function ensureMayBeBound(User $user, DeviceChangeRequest $changeRequest): void
    {
        $refusal = match (true) {
            $user->isDeactivated() => 'account_disabled',
            Block::isActiveFor(BlockType::Device, $changeRequest->device_identifier) => 'device_blocked',
            default => null,
        };

        if ($refusal !== null) {
            throw ApiException::forField(ErrorCode::ValidationFailed, 'decision', __('validation.custom.decision.'.$refusal));
        }
    }

    private function hasSession(Device $device): bool
    {
        return PersonalAccessToken::query()->where('device_id', $device->id)->exists();
    }

    private function bind(DeviceChangeRequest $changeRequest, User $approvedBy): void
    {
        $device = new Device([
            'user_id' => $changeRequest->user_id,
            'identifier' => $changeRequest->device_identifier,
            'name' => $changeRequest->device_name,
            'app_version' => $changeRequest->app_version,
            'bound_at' => now(),
        ]);
        $device->forceFill(['approved_by' => $approvedBy->id])->save();
        $device->recordAudit(AuditAction::DeviceBind, after: $device->auditSnapshot());
    }
}
