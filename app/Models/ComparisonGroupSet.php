<?php

namespace App\Models;

use App\Enums\SystemRole;
use App\Models\Concerns\Auditable;
use App\Support\BusinessCalendar;
use Database\Factories\ComparisonGroupSetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * All the comparison groups, from a month until the next set.
 *
 * @property int $id
 * @property string $effective_month Y-m
 * @property Collection<int, ComparisonGroupVersion> $versions
 */
#[Fillable(['effective_month'])]
class ComparisonGroupSet extends Model
{
    use Auditable;

    /** @use HasFactory<ComparisonGroupSetFactory> */
    use HasFactory;

    /**
     * The groups of a month (Y-m).
     */
    public static function inForce(string $month): ?self
    {
        return self::query()
            ->with('versions.users')
            ->where('effective_month', '<=', $month)
            ->orderByDesc('effective_month')
            ->first();
    }

    /**
     * The groups a set for a month to come may keep: those of that month, then
     * those of the current one, or a group left out by mistake could not return.
     *
     * @return Collection<int, ComparisonGroupVersion>
     */
    public static function knownFrom(string $month): Collection
    {
        $versions = new Collection;

        foreach ([$month, app(BusinessCalendar::class)->currentMonth()] as $of) {
            $versions = $versions->merge(self::inForce($of)->versions ?? []);
        }

        return $versions;
    }

    /**
     * @return HasMany<ComparisonGroupVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(ComparisonGroupVersion::class)->orderBy('id');
    }

    /**
     * The one group an employee is compared in: the one that names them, before
     * the one of their role. None when their role has no score.
     */
    public function groupOf(User $user): ?ComparisonGroupVersion
    {
        $role = SystemRole::tryFrom((string) $user->roles->first()?->name);

        return $role === null ? null : $this->groupFor($user->id, $role);
    }

    /**
     * The same, by a role they may have had before.
     */
    public function groupFor(int $userId, SystemRole $role): ?ComparisonGroupVersion
    {
        if (! in_array($role, SystemRole::rated(), true)) {
            return null;
        }

        return $this->versions->first(fn (ComparisonGroupVersion $group): bool => $group->users->contains($userId))
            ?? $this->versions->first(fn (ComparisonGroupVersion $group): bool => in_array($role->value, $group->role_keys, true));
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return ['effective_month' => $this->effective_month, 'groups' => $this->groupsSnapshot()];
    }

    /**
     * @return list<array{id: int, name: string, role_keys: list<string>, user_ids: list<int>, agent_coefficient: string}>
     */
    public function groupsSnapshot(): array
    {
        return array_values($this->versions->map(fn (ComparisonGroupVersion $group): array => [
            'id' => $group->comparison_group_id,
            'name' => $group->name,
            'role_keys' => $group->role_keys,
            'user_ids' => array_values($group->users->modelKeys()),
            'agent_coefficient' => $group->agent_coefficient,
        ])->all());
    }
}
