<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\SystemRole;
use App\Models\ComparisonGroup;
use App\Models\ComparisonGroupSet;
use App\Models\ComparisonGroupVersion;
use Illuminate\Support\Facades\DB;

final readonly class SaveComparisonGroups
{
    private const int INITIAL_COEFFICIENT = 1;

    /**
     * Replaces all the groups from a month on: one sent without an id is new,
     * and one left out is gone from that month. Sets of later months stay as
     * they are.
     *
     * @param  string  $month  Y-m, a month to come.
     * @param  list<array{id?: ?int, name: string, role_keys?: list<string>, user_ids?: list<int>, agent_coefficient?: int|float}>  $groups
     */
    public function handle(string $month, array $groups): ComparisonGroupSet
    {
        return DB::transaction(function () use ($month, $groups): ComparisonGroupSet {
            // One save at a time, also when the month has no set to lock.
            ComparisonGroupSet::query()->orderBy('effective_month')->lockForUpdate()->get();

            $before = ComparisonGroupSet::inForce($month);
            // Reversed, for the month's own coefficient to win over the current one.
            $coefficients = ComparisonGroupSet::knownFrom($month)->reverse()->pluck('agent_coefficient', 'comparison_group_id');
            $set = ComparisonGroupSet::query()->firstOrCreate(['effective_month' => $month]);
            $set->versions()->delete();

            foreach ($groups as $group) {
                $id = $group['id'] ?? null;

                /** @var ComparisonGroupVersion $version */
                $version = $set->versions()->create([
                    'comparison_group_id' => $id ?? ComparisonGroup::query()->create()->id,
                    'name' => $group['name'],
                    'role_keys' => $this->ordered($group['role_keys'] ?? []),
                    'agent_coefficient' => $group['agent_coefficient'] ?? $coefficients[$id] ?? self::INITIAL_COEFFICIENT,
                ]);
                $version->users()->attach($group['user_ids'] ?? []);
            }

            $set->load('versions.users');

            if ($before?->groupsSnapshot() !== $set->groupsSnapshot()) {
                $set->recordAudit(AuditAction::ComparisonGroupUpdate, $before?->auditSnapshot() ?? [], $set->auditSnapshot());
            }

            return $set;
        });
    }

    /**
     * @param  list<string>  $roleKeys
     * @return list<string>
     */
    private function ordered(array $roleKeys): array
    {
        return array_values(array_intersect(array_column(SystemRole::cases(), 'value'), $roleKeys));
    }
}
