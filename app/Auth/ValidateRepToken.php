<?php

namespace App\Auth;

use App\Actions\RecordSecurityEvent;
use App\Enums\BlockType;
use App\Enums\ErrorCode;
use App\Enums\SecurityEventKind;
use App\Enums\UserType;
use App\Exceptions\ApiException;
use App\Models\Block;
use App\Models\PersonalAccessToken;
use App\Models\User;

/**
 * What the `rep` guard checks beyond Sanctum's own rules: the token's device
 * is still bound and neither it nor its owner is barred.
 */
final readonly class ValidateRepToken
{
    public function __construct(private RecordSecurityEvent $recordSecurityEvent) {}

    /**
     * @throws ApiException When the token is valid but its owner may not enter.
     */
    public function __invoke(PersonalAccessToken $token, bool $isValid): bool
    {
        $user = $token->tokenable;
        $device = $token->device;

        if (! $isValid || ! $user instanceof User || $user->type !== UserType::Rep || $device === null) {
            return false;
        }

        $errorCode = match (true) {
            Block::isActiveFor(BlockType::Device, $device->identifier) => ErrorCode::DeviceBlocked,
            // The contract has no code of its own for a blocked phone.
            Block::isActiveFor(BlockType::Phone, $user->phone) => ErrorCode::AccountDisabled,
            default => null,
        };

        if ($errorCode !== null) {
            $this->recordSecurityEvent->handle(SecurityEventKind::BlockedAttempt, phone: $user->phone, deviceIdentifier: $device->identifier);

            throw new ApiException($errorCode);
        }

        if ($user->isDeactivated()) {
            throw new ApiException(ErrorCode::AccountDisabled);
        }

        if ($device->isRevoked()) {
            $this->recordSecurityEvent->handle(SecurityEventKind::UnboundDevice, phone: $user->phone, deviceIdentifier: $device->identifier);

            return false;
        }

        return true;
    }
}
