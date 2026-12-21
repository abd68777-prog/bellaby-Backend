<?php

namespace App\Models;

use App\Enums\UserType;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $name
 * @property UserType $type
 * @property ?string $email
 * @property ?string $phone
 * @property ?string $clerk_user_id
 * @property ?CarbonImmutable $deactivated_at
 */
#[Fillable(['name', 'type', 'email', 'phone'])]
#[Hidden(['clerk_user_id'])]
class User extends Authenticatable
{
    /** @use HasApiTokens<PersonalAccessToken> */
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use Notifiable;

    protected static function booted(): void
    {
        // The Clerk account was matched by email: a new email needs a new match.
        static::updating(function (self $user): void {
            if ($user->isDirty('email') && ! $user->isDirty('clerk_user_id')) {
                $user->clerk_user_id = null;
            }
        });
    }

    public function isDeactivated(): bool
    {
        return $this->deactivated_at !== null;
    }

    /**
     * @return HasMany<Device, $this>
     */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    /**
     * @return Attribute<?string, ?string>
     */
    protected function email(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => $value === null ? null : Str::lower($value));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => UserType::class,
            'deactivated_at' => 'immutable_datetime',
        ];
    }
}
