<?php

namespace App\Auth;

use App\Enums\SystemRole;
use App\Enums\UserType;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The part of the data a user may see: a representative their own, an agent
 * their agency's, a supervisor their governorates', everyone else all of it.
 * Rows that a limited user has no link to are hidden, never shown.
 */
final readonly class DataScope
{
    /**
     * @param  ?list<int>  $governorateIds  Null when governorates do not limit the user.
     */
    private function __construct(
        private bool $isLimited,
        private ?int $repId = null,
        private ?int $agentId = null,
        private ?array $governorateIds = null,
    ) {}

    public static function of(User $user): self
    {
        $governorateIds = fn (): array => $user->governorates->modelKeys();

        return match (true) {
            $user->type === UserType::Rep => new self(true, repId: $user->id, governorateIds: $governorateIds()),
            $user->hasRole(SystemRole::Agent), $user->agent_id !== null => new self(true, agentId: $user->agent_id, governorateIds: $governorateIds()),
            $user->hasRole(SystemRole::Supervisor), self::hasCustomRoleWithGovernorates($user) => new self(true, governorateIds: $governorateIds()),
            default => new self(false),
        };
    }

    public function isLimited(): bool
    {
        return $this->isLimited;
    }

    /**
     * Rows that belong to a representative, by their user id.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public function limitByRep(Builder $query, string $column = 'user_id'): void
    {
        if (! $this->isLimited) {
            return;
        }

        if ($this->repId !== null) {
            $query->where($column, $this->repId);
        } elseif ($this->agentId === null && $this->governorateIds !== null) {
            $query->whereIn($column, User::query()
                ->select('id')
                ->where('type', UserType::Rep)
                ->whereHas('governorates', fn (Builder $governorates) => $governorates->whereKey($this->governorateIds)));
        } else {
            $query->whereRaw('1 = 0');
        }
    }

    /**
     * Rows that belong to an agent.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public function limitByAgent(Builder $query, string $column = 'agent_id'): void
    {
        if ($this->isLimited) {
            $query->whereIn($column, array_filter([$this->agentId]));
        }
    }

    /**
     * Rows that belong to a place.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public function limitByGovernorate(Builder $query, string $column = 'governorate_id'): void
    {
        if ($this->isLimited) {
            $query->whereIn($column, $this->governorateIds ?? []);
        }
    }

    /**
     * The contract gives the system roles their scope. For a role IT created,
     * assigning governorates to the user is what limits it.
     */
    private static function hasCustomRoleWithGovernorates(User $user): bool
    {
        return $user->governorates->isNotEmpty() && $user->roles->contains('is_system', false);
    }
}
