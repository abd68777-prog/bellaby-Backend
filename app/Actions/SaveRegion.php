<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Models\Region;
use Illuminate\Support\Facades\DB;

final readonly class SaveRegion
{
    /**
     * @param  array{country_id: int, name: string, class: string}  $input
     */
    public function create(array $input): Region
    {
        return DB::transaction(function () use ($input): Region {
            $region = Region::query()->create($input);
            $region->recordAudit(AuditAction::RegionCreate, after: $region->auditSnapshot());

            return $region;
        });
    }

    /**
     * @param  array{name?: string, class?: string}  $changes
     */
    public function update(Region $region, array $changes): void
    {
        DB::transaction(function () use ($region, $changes): void {
            $region = Region::query()->lockForUpdate()->findOrFail($region->id);

            if ((clone $region)->fill($changes)->isDirty()) {
                $region->audited(AuditAction::RegionUpdate, fn () => $region->update($changes));
            }
        });
    }
}
