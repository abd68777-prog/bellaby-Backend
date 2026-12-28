<?php

namespace App\Auth;

use App\Actions\RecordSecurityEvent;
use App\Enums\SecurityEventKind;
use App\Enums\UserType;
use App\Exceptions\ApiException;
use App\Models\PersonalAccessToken;
use App\Models\User;

/**
 * What the `rep` guard checks beyond Sanctum's own rules: the token's device
 * is still bound and neither it nor its owner is barred.
 */
final readonly class ValidateRepToken
{
    public function __construct(
        private RepAccess $repAccess,
        private RecordSecurityEvent $recordSecurityEvent,
    ) {}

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

        $denial = $this->repAccess->denialFor($user, $device->identifier);

        if ($denial !== null) {
            throw new ApiException($denial);
        }

        if ($device->isRevoked()) {
            $this->recordSecurityEvent->handle(SecurityEventKind::UnboundDevice, phone: $user->phone, deviceIdentifier: $device->identifier);

            return false;
        }

        return true;
    }
}
