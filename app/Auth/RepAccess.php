<?php

namespace App\Auth;

use App\Actions\RecordSecurityEvent;
use App\Enums\BlockType;
use App\Enums\ErrorCode;
use App\Enums\SecurityEventKind;
use App\Models\Block;
use App\Models\User;

/**
 * Whether a representative may use the app at all, on a given phone.
 */
final readonly class RepAccess
{
    public function __construct(private RecordSecurityEvent $recordSecurityEvent) {}

    /**
     * Why the representative may not enter, or null when nothing is in the way.
     */
    public function denialFor(User $user, string $deviceIdentifier): ?ErrorCode
    {
        $errorCode = match (true) {
            Block::isActiveFor(BlockType::Device, $deviceIdentifier) => ErrorCode::DeviceBlocked,
            // The contract has no code of its own for a blocked phone.
            Block::isActiveFor(BlockType::Phone, $user->phone) => ErrorCode::AccountDisabled,
            default => null,
        };

        if ($errorCode !== null) {
            $this->recordSecurityEvent->handle(SecurityEventKind::BlockedAttempt, phone: $user->phone, deviceIdentifier: $deviceIdentifier);

            return $errorCode;
        }

        return $user->isDeactivated() ? ErrorCode::AccountDisabled : null;
    }
}
