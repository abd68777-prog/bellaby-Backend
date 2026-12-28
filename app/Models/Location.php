<?php

namespace App\Models;

use App\Auth\DataScope;
use App\Enums\LocationType;
use App\Enums\SystemRole;
use App\Enums\UserType;
use App\Models\Concerns\Auditable;
use Database\Factories\LocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A place that holds stock.
 *
 * @property int $id
 * @property LocationType $type
 * @property ?string $name Of a warehouse; the others take their holder's.
 * @property ?int $user_id
 * @property ?int $agent_id
 * @property bool $is_active
 * @property ?User $user
 * @property ?Agent $agent
 * @property ?User $agentUser
 */
#[Fillable(['type', 'name', 'user_id', 'agent_id', 'is_active'])]
class Location extends Model
{
    use Auditable;

    /** @use HasFactory<LocationFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    /**
     * The representative whose bag it is.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * The account of the agent whose store it is.
     *
     * @return HasOne<User, $this>
     */
    public function agentUser(): HasOne
    {
        return $this->hasOne(User::class, 'agent_id', 'agent_id')->orderBy('id');
    }

    /**
     * Needs `user` and `agent` loaded for a list.
     */
    public function displayName(): string
    {
        return (string) match ($this->type) {
            LocationType::Warehouse => $this->name,
            LocationType::Agent => $this->agent?->name,
            LocationType::Rep => $this->user?->name,
        };
    }

    /**
     * An agent and a representative see their own place, a warehouse worker the
     * warehouses, a supervisor the warehouses and the representatives of their
     * governorates, everyone else all of them.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        if ($viewer->type !== UserType::Rep && $viewer->hasRole(SystemRole::WarehouseWorker)) {
            $query->where('locations.type', LocationType::Warehouse);

            return;
        }

        $scope = DataScope::of($viewer);

        if (! $scope->isLimited()) {
            return;
        }

        if ($viewer->type === UserType::Rep) {
            $query->where('locations.user_id', $viewer->id);
        } elseif ($viewer->agent_id !== null || $viewer->hasRole(SystemRole::Agent)) {
            $query->whereIn('locations.agent_id', array_filter([$viewer->agent_id]));
        } else {
            $query->where(fn (Builder $places) => $places
                ->where('locations.type', LocationType::Warehouse)
                ->orWhere(fn (Builder $reps) => $scope->limitByRep($reps, 'locations.user_id')));
        }
    }

    /**
     * The place of a representative, or of an agent's account.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOfUser(Builder $query, int $userId): void
    {
        $query->where(fn (Builder $places) => $places
            ->where('locations.user_id', $userId)
            ->orWhere('locations.agent_id', User::query()->select('agent_id')->whereKey($userId)));
    }

    /**
     * Keeps the place of a representative's account with the account.
     */
    public static function keepFor(User $user): void
    {
        if ($user->type === UserType::Rep) {
            self::query()->updateOrCreate(['user_id' => $user->id], ['type' => LocationType::Rep, 'is_active' => ! $user->isDeactivated()]);
        } elseif ($user->wasChanged('type')) {
            self::query()->where('user_id', $user->id)->update(['is_active' => false]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return ['type' => $this->type, 'name' => $this->name];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['type' => LocationType::class, 'is_active' => 'boolean'];
    }
}
