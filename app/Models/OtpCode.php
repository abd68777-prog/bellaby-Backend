<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * A sign-in code sent to a representative's phone. Only the latest one of a
 * phone works.
 *
 * @property int $id
 * @property string $phone
 * @property string $code_hash
 * @property int $wrong_attempts
 * @property CarbonImmutable $expires_at
 * @property ?CarbonImmutable $used_at
 * @property CarbonImmutable $created_at
 */
#[Fillable(['phone', 'code_hash', 'wrong_attempts', 'expires_at', 'used_at'])]
class OtpCode extends Model
{
    use MassPrunable;

    public const int LIFETIME_SECONDS = 300;

    public const int MAX_WRONG_ATTEMPTS = 5;

    public const int RESEND_AFTER_SECONDS = 60;

    public const int MAX_PER_HOUR = 5;

    /**
     * How long until another code may be sent to the phone.
     */
    public static function secondsUntilNext(string $phone): int
    {
        $sentAt = self::query()
            ->where('phone', $phone)
            ->where('created_at', '>', now()->subHour())
            ->latest('id')
            ->limit(self::MAX_PER_HOUR)
            ->pluck('created_at');

        $allowedAt = max(
            $sentAt->first()?->addSeconds(self::RESEND_AFTER_SECONDS) ?? now(),
            $sentAt->count() === self::MAX_PER_HOUR ? $sentAt->last()->addHour() : now(),
        );

        return max(0, (int) ceil(now()->diffInSeconds($allowedAt)));
    }

    /**
     * With the application's key, because six digits alone are quickly guessed
     * from a plain hash.
     */
    public static function hash(string $phone, string $code): string
    {
        return hash_hmac('sha256', "{$phone}|{$code}", config()->string('app.key'));
    }

    public function isUsable(): bool
    {
        return $this->used_at === null
            && $this->wrong_attempts < self::MAX_WRONG_ATTEMPTS
            && $this->expires_at->isFuture();
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDay());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'wrong_attempts' => 'integer',
            'expires_at' => 'immutable_datetime',
            'used_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
