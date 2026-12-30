<?php

namespace App\Models;

use App\Auth\DataScope;
use App\Enums\Department;
use App\Enums\ErrorCode;
use App\Enums\SystemRole;
use App\Enums\UserType;
use App\Exceptions\ApiException;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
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
 * @property ?CarbonImmutable $scope_changed_at When the governorates last changed.
 * @property ?string $photo_upload_id
 * @property ?CarbonImmutable $last_login_at
 * @property ?CarbonImmutable $deactivated_at
 * @property ?string $deactivation_reason
 * @property CarbonImmutable $created_at
 * @property ?User $manager
 * @property ?Agent $agent
 * @property ?Upload $photo
 * @property ?Device $currentDevice
 * @property Collection<int, Governorate> $governorates
 * @property Collection<int, Role> $roles
 */
#[Fillable(['name', 'type', 'email', 'phone', 'agent_id', 'department', 'is_department_head', 'manager_id', 'photo_upload_id'])]
#[Hidden(['clerk_user_id'])]
class User extends Authenticatable
{
    use Auditable;

    /** @use HasApiTokens<PersonalAccessToken> */
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasRoles {
        hasPermissionTo as holdsPermissionTo;
    }
    use Notifiable;

    /**
     * The guard every role and permission is filed under.
     */
    public const string PERMISSION_GUARD = 'clerk';

    /** @var array<string, mixed> */
    protected $attributes = ['is_department_head' => false];

    protected static function booted(): void
    {
        // A representative carries stock: their place comes with the account.
        static::saved(function (self $user): void {
            if ($user->wasRecentlyCreated || $user->wasChanged(['type', 'deactivated_at'])) {
                Location::keepFor($user);
            }
        });

        // The Clerk account was matched by email: a new email needs a new match.
        static::updating(function (self $user): void {
            if ($user->isDirty('email') && ! $user->isDirty('clerk_user_id')) {
                $user->clerk_user_id = null;
            }
        });
    }

    /**
     * The place of a representative's stock.
     *
     * @return HasOne<Location, $this>
     */
    public function stockLocation(): HasOne
    {
        return $this->hasOne(Location::class);
    }

    /**
     * Whom the viewer may look up: holders of `users.view` everyone, others the
     * representatives of their scope.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, self $viewer): void
    {
        if ($viewer->checkPermissionTo('users.view')) {
            return;
        }

        $query->where('users.type', UserType::Rep);
        DataScope::of($viewer)->limitByRep($query, 'users.id');
    }

    /**
     * Whom the assigner may give tasks to: the executive every employee, others
     * their direct team. An agent's account is not an employee's.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAssignableBy(Builder $query, self $assigner): void
    {
        $query
            ->whereNull('users.deactivated_at')
            ->whereNull('users.agent_id')
            ->whereKeyNot($assigner->id)
            ->unless($assigner->hasRole(SystemRole::Executive), fn (Builder $query) => $query->where('users.manager_id', $assigner->id));
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return [
            'name' => $this->name,
            'type' => $this->type,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->roles()->value('name'),
            'department' => $this->department,
            'is_department_head' => $this->is_department_head,
            'manager_id' => $this->manager_id,
            'agent_id' => $this->agent_id,
            'governorate_ids' => $this->governorates()->orderBy('governorates.id')->pluck('governorates.id')->all(),
            'photo_upload_id' => $this->photo_upload_id,
            'deactivated_at' => $this->deactivated_at,
            'deactivation_reason' => $this->deactivation_reason,
        ];
    }

    public function isDeactivated(): bool
    {
        return $this->deactivated_at !== null;
    }

    /**
     * The package's check, widened by a current delegation: the middleware,
     * `can` and `checkPermissionTo` all come through here. Use
     * `holdsPermissionTo` for what the user's own role grants.
     *
     * @param  string|Permission  $permission
     */
    public function hasPermissionTo($permission, ?string $guardName = null): bool
    {
        return $this->holdsPermissionTo($permission, $guardName)
            || $this->delegatorOf(is_string($permission) ? $permission : $permission->name) !== null;
    }

    /**
     * Whose delegation the user acts by when using a permission, for the audit
     * log. Null when their own role grants it, or nothing does.
     */
    public function actingOnBehalfOf(string $permission): ?self
    {
        return $this->holdsPermissionTo($permission) ? null : $this->delegatorOf($permission);
    }

    /**
     * The role's permissions and the delegated ones.
     *
     * @return list<string>
     */
    public function permissionKeys(): array
    {
        $delegator = $this->currentDelegator();

        return array_values($this->getAllPermissions()->pluck('name')
            ->merge($delegator?->delegablePermissionKeys() ?? [])
            ->unique()
            ->sort()
            ->all());
    }

    /**
     * What the user passes on by delegating.
     *
     * @return list<string>
     */
    public function delegablePermissionKeys(): array
    {
        return array_values($this->getAllPermissions()->where('is_delegable', true)->pluck('name')->all());
    }

    /**
     * Who delegated to the user for today. A closed account passes nothing on.
     */
    public function currentDelegation(): ?Delegation
    {
        if ($this->type !== UserType::Web) {
            return null;
        }

        return Delegation::query()->current()
            ->where('delegate_id', $this->id)
            ->whereRelation('delegator', 'deactivated_at', null)
            ->first();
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
        if (in_array($this->id, $ownerIds, true) && ! $this->holdsPermissionTo($permission)) {
            throw new ApiException(ErrorCode::SelfDecisionForbidden);
        }
    }

    /**
     * Roles and permissions are shared by the `clerk` and `rep` guards; the
     * package files them under one name. Not the default guard of the config:
     * a request of the app changes that to its own.
     */
    public function guardName(): string
    {
        return self::PERMISSION_GUARD;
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
     * The same phone as a relation, for lists to load at once.
     *
     * @return HasOne<Device, $this>
     */
    public function currentDevice(): HasOne
    {
        return $this->hasOne(Device::class)->ofMany(['id' => 'max'], fn (Builder $devices) => $devices->whereNull('revoked_at'));
    }

    /**
     * @return HasOne<EmploymentContract, $this>
     */
    public function contract(): HasOne
    {
        return $this->hasOne(EmploymentContract::class);
    }

    /**
     * @return BelongsTo<Upload, $this>
     */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(Upload::class, 'photo_upload_id');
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

    private function currentDelegator(): ?self
    {
        return $this->currentDelegation()?->delegator;
    }

    private function delegatorOf(string $permission): ?self
    {
        $delegator = $this->currentDelegator();

        return $delegator !== null && in_array($permission, $delegator->delegablePermissionKeys(), true) ? $delegator : null;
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
            'last_login_at' => 'immutable_datetime',
            'scope_changed_at' => 'immutable_datetime',
            'deactivated_at' => 'immutable_datetime',
        ];
    }
}
