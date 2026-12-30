<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\SystemRole;
use App\Models\KpiWeightSet;
use Illuminate\Support\Facades\DB;

final readonly class SaveKpiWeights
{
    /**
     * A second save for the same month replaces the first. Sets of later months
     * stay as they are.
     *
     * @param  string  $month  Y-m, a month to come.
     * @param  array<string, int>  $weights  By the indicator's key.
     */
    public function handle(SystemRole $role, string $month, array $weights): KpiWeightSet
    {
        return DB::transaction(function () use ($role, $month, $weights): KpiWeightSet {
            // One save at a time, also when the month has no set to lock.
            KpiWeightSet::query()->where('role_key', $role)->orderBy('effective_month')->lockForUpdate()->get();

            $before = KpiWeightSet::inForce($role, $month);
            $set = KpiWeightSet::query()->updateOrCreate(['role_key' => $role, 'effective_month' => $month], ['weights' => $weights]);

            if ($before?->orderedWeights() !== $set->orderedWeights()) {
                $set->recordAudit(AuditAction::KpiWeightUpdate, $before?->auditSnapshot() ?? [], $set->auditSnapshot());
            }

            return $set;
        });
    }
}
