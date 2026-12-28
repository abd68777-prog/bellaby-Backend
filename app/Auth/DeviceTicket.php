<?php

namespace App\Auth;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * The contract's `device_token`: proof that a representative entered a right
 * code on a phone that is not theirs yet. It is encrypted, so nothing is stored
 * until they ask for the change.
 */
final readonly class DeviceTicket
{
    private const int LIFETIME_DAYS = 7;

    private const string PURPOSE = 'device-change';

    private function __construct(
        public User $user,
        public string $deviceIdentifier,
        public ?string $deviceName,
        public string $appVersion,
        public CarbonImmutable $issuedAt,
    ) {}

    public static function issue(User $user, string $deviceIdentifier, ?string $deviceName, string $appVersion): string
    {
        return Crypt::encryptString(json_encode([
            'purpose' => self::PURPOSE,
            'user_id' => $user->id,
            'device_identifier' => $deviceIdentifier,
            'device_name' => $deviceName,
            'app_version' => $appVersion,
            'issued_at' => now()->getTimestamp(),
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * Null when the token is forged or too old.
     */
    public static function read(string $deviceToken): ?self
    {
        try {
            $data = json_decode(Crypt::decryptString($deviceToken), true);
        } catch (DecryptException) {
            return null;
        }

        if (! is_array($data) || ($data['purpose'] ?? null) !== self::PURPOSE) {
            return null;
        }

        $issuedAt = CarbonImmutable::createFromTimestamp($data['issued_at']);
        $user = User::query()->find($data['user_id']);

        if ($user === null || $issuedAt->addDays(self::LIFETIME_DAYS)->isPast()) {
            return null;
        }

        return new self($user, $data['device_identifier'], $data['device_name'], $data['app_version'], $issuedAt);
    }
}
