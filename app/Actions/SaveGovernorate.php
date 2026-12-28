<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Models\Governorate;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class SaveGovernorate
{
    public function __construct(private BusinessCalendar $calendar) {}

    /**
     * @param  array{region_id: int, name: string}  $input
     */
    public function create(array $input): Governorate
    {
        return DB::transaction(function () use ($input): Governorate {
            $governorate = Governorate::query()->create($input);
            $this->countIn($governorate, $this->calendar->currentMonth());
            $governorate->recordAudit(AuditAction::GovernorateCreate, after: $governorate->auditSnapshot());

            return $governorate;
        });
    }

    /**
     * A move to another region changes nothing that hangs on the governorate;
     * the totals by region follow it from the next month.
     *
     * @param  array{region_id?: int, name?: string}  $changes
     */
    public function update(Governorate $governorate, array $changes): void
    {
        DB::transaction(function () use ($governorate, $changes): void {
            $governorate = Governorate::query()->lockForUpdate()->findOrFail($governorate->id);
            $changed = (clone $governorate)->fill($changes);

            if (! $changed->isDirty()) {
                return;
            }

            $governorate->audited(AuditAction::GovernorateUpdate, fn () => $governorate->update($changes));

            if ($changed->isDirty('region_id')) {
                $this->countIn($governorate, $this->nextMonth());
            }
        });
    }

    private function countIn(Governorate $governorate, string $month): void
    {
        DB::table('governorate_regions')->updateOrInsert(
            ['governorate_id' => $governorate->id, 'effective_month' => $month],
            ['region_id' => $governorate->region_id],
        );
    }

    private function nextMonth(): string
    {
        return CarbonImmutable::parse($this->calendar->currentMonth().'-01')->addMonth()->format('Y-m');
    }
}
