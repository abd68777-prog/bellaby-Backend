<?php

namespace App\Models;

use App\Enums\Department;
use App\Enums\ErrorCode;
use App\Enums\UserType;
use App\Exceptions\ApiException;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property UserType $type
 * @property ?string $email
 * @property ?string $phone
 * @property ?string $clerk_user_id
 * @property ?int $agent_id
 * @property ?Department $department
 * @property bool $is_department_head
 * @property ?int $manager_id
 * @property ?CarbonImmutable $deactivated_at
 * @property CarbonImmutable $created_at
 * @property ?User $manager
 * @property ?Agent $agent
 * @property Collection<int, Governorate> $governorates
 * @property Collection<int, Role> $roles
 */
#[Fillable(['name', 'type', 'email', 'phone', 'agent_id', 'department', 'is_department_head', 'manager_id'])]
#[Hidden(['clerk_user_id'])]
class User extends Authenticatable
{
    /** @use HasApiTokens<PersonalAccessToken> */
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasRoles;
    use Notifiable;

    /** @var array<string, mixed> */
    protected $attributes = ['is_department_head' => false];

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
     * Whoever acts by a temporary delegation may not decide on what is their
     * own. The role that holds the permission itself may: nobody is above it.
     *
     * @param  ?int  ...$ownerIds  Who created the request or is its subject.
     *
     * @throws ApiException
     */
    public function ensureMayDecide(string $permission, ?int ...$ownerIds): void
    {
        if (in_array($this->id, $ownerIds, true) && ! $this->checkPermissionTo($permission)) {
            throw new ApiException(ErrorCode::SelfDecisionForbidden);
        }
    }

    /**
     * Roles and permissions are shared by the `clerk` and `rep` guards; the
     * package files them under one name.
     */
    public function guardName(): string
    {
        return config()->string('auth.defaults.guard');
    }

    /**
     * The user's geographic scope.
     *
     * @return BelongsToMany<Governorate, $this>
     */
    public function governorates(): BelongsToMany
    {
        return $this->belongsToMany(Governorate::class);
    }

    /**
     * @return HasMany<Device, $this>
     */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    /**
     * The one phone the representative may work on.
     */
    public function boundDevice(): ?Device
    {
        return $this->devices()->whereNull('revoked_at')->latest('id')->first();
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class);
    }

    /**
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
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
            'department' => Department::class,
            'is_department_head' => 'boolean',
            'deactivated_at' => 'immutable_datetime',
        ];
    }
}
