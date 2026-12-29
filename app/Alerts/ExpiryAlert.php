<?php

namespace App\Alerts;

use App\Enums\LocationType;
use App\Enums\NotificationType;
use App\Enums\SettingGroup;
use App\Models\Batch;
use App\Models\Setting;
use App\Models\User;
use App\Support\BusinessCalendar;
use App\Support\Stock\Balances;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Batches that expire within the days of the setting, or did, wherever some is
 * left. An agent is told of their own, logistics of the warehouses and the
 * representatives' bags.
 */
final readonly class ExpiryAlert implements ScheduledAlert
{
    public function __construct(private BusinessCalendar $calendar) {}

    public function type(): NotificationType
    {
        return NotificationType::ExpiryAlert;
    }

    /**
     * @return iterable<DueAlert>
     */
    public function due(): iterable
    {
        $days = (int) Setting::valuesOf(SettingGroup::General)['expiry_alert_days'];

        $places = DB::query()
            ->fromSub(Balances::query(), 's')
            ->join('locations', 'locations.id', 's.location_id')
            ->where('s.quantity', '>', 0)
            ->where('s.expiry_date', '<=', CarbonImmutable::parse($this->calendar->today())->addDays($days)->toDateString())
            ->orderBy('s.expiry_date')
            ->orderBy('s.batch_id')
            ->get(['s.batch_id', 'locations.type', 'locations.agent_id'])
            ->groupBy('batch_id');

        $batches = Batch::query()->with('item')->findMany($places->keys())->keyBy('id');
        $logistics = User::permission('transfers.create')->whereNull('deactivated_at')->get();
        $agents = User::query()
            ->whereNull('deactivated_at')
            ->whereIn('agent_id', $places->flatten(1)->pluck('agent_id')->filter()->unique())
            ->get();

        foreach ($places as $batchId => $holding) {
            $batch = $batches->findOrFail($batchId);
            $recipients = $agents->whereIn('agent_id', $holding->pluck('agent_id')->filter());

            if ($holding->contains(fn (\stdClass $place): bool => $place->type !== LocationType::Agent->value)) {
                $recipients = $recipients->merge($logistics);
            }

            yield new DueAlert($batch->id, "{$batch->item->name} — {$batch->batch_no}: {$batch->expiry_date}", $recipients);
        }
    }
}
