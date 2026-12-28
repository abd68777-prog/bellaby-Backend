<?php

namespace App\Models;

use App\Enums\AuditAction;
use App\Enums\DeviceStatus;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\DeviceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\NewAccessToken;

/**
 * A phone bound to a representative.
 *
 * @property int $id
 * @property int $user_id
 * @property string $identifier
 * @property ?string $name
 * @property ?string $app_version
 * @property ?string $push_token
 * @property CarbonImmutable $bound_at
 * @property ?CarbonImmutable $last_sync_at
 * @property ?CarbonImmutable $revoked_at
 * @property ?string $revoke_reason
 * @property ?int $approved_by
 * @property User $user
 * @property ?User $approvedBy
 */
#[Fillable(['user_id', 'identifier', 'name', 'app_version', 'push_token', 'bound_at'])]
class Device extends Model
{
    use Auditable;

    /** @use HasFactory<DeviceFactory> */
    use HasFactory;

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function status(): DeviceStatus
    {
        return $this->isRevoked() ? DeviceStatus::Revoked : DeviceStatus::Active;
    }

    /**
     * Whether nothing came from the phone after an instant. One that never
     * synced counts from the day it was bound.
     */
    public function isStaleSince(CarbonImmutable $instant): bool
    {
        return ($this->last_sync_at ?? $this->bound_at)->lessThanOrEqualTo($instant);
    }

    /**
     * Unbinds the phone and ends its session.
     */
    public function revoke(string $reason): void
    {
        $this->audited(AuditAction::DeviceRevoke, function () use ($reason): void {
            $this->forceFill(['revoked_at' => now(), 'revoke_reason' => $reason, 'push_token' => null])->save();
            PersonalAccessToken::query()->where('device_id', $this->id)->delete();
        });
    }

    /**
     * Signs the representative in on this device, in place of its last session.
     */
    public function issueToken(): NewAccessToken
    {
        return DB::transaction(function (): NewAccessToken {
            PersonalAccessToken::query()->where('device_id', $this->id)->delete();

            $token = $this->user->createToken('rep-app');
            $token->accessToken->forceFill(['device_id' => $this->id])->save();
            $this->user->forceFill(['last_login_at' => now()])->save();

            return $token;
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return [
            'user_id' => $this->user_id,
            'device_id' => $this->identifier,
            'name' => $this->name,
            'app_version' => $this->app_version,
            'revoked_at' => $this->revoked_at,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Who let the phone replace another one. Nobody for a first phone.
     *
     * @return BelongsTo<User, $this>
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bound_at' => 'immutable_datetime',
            'last_sync_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }
}
