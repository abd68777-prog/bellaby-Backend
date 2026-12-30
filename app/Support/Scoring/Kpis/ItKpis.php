<?php

namespace App\Support\Scoring\Kpis;

use App\Enums\Kpi;
use App\Enums\SecurityEventKind;
use App\Models\DeviceChangeRequest;
use App\Models\SecurityEvent;
use App\Support\BusinessCalendar;
use App\Support\Scoring\Measure;
use App\Support\Scoring\ScoringPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * What came in during the month and was handled in time, the same for everyone
 * in IT.
 */
final readonly class ItKpis implements RoleKpis
{
    private const int WORK_HOURS = 24;

    public function __construct(private BusinessCalendar $calendar) {}

    public function measure(ScoringPeriod $period, Collection $users, array $repTotals): array
    {
        $requests = DeviceChangeRequest::query()
            ->where('created_at', '>=', $period->start)
            ->where('created_at', '<', $period->end)
            ->get(['id', 'created_at', 'decided_at'])
            ->map(fn (DeviceChangeRequest $request): ?bool => $this->wasInTime($request->created_at, $request->decided_at));
        // The server deals with a blocked one by itself.
        $events = SecurityEvent::query()
            ->where('kind', '!=', SecurityEventKind::BlockedAttempt)
            ->where('occurred_at', '>=', $period->start)
            ->where('occurred_at', '<', $period->end)
            ->get(['id', 'occurred_at', 'handled_at'])
            ->map(fn (SecurityEvent $event): ?bool => $this->wasInTime($event->occurred_at, $event->handled_at));

        return array_fill_keys($users->modelKeys(), [
            Kpi::DeviceRequests->value => $this->shareInTime(array_values($requests->all())),
            Kpi::SecurityEvents->value => $this->shareInTime(array_values($events->all())),
        ]);
    }

    /**
     * Null while it waits and there is still time.
     */
    private function wasInTime(CarbonImmutable $from, ?CarbonImmutable $handledAt): ?bool
    {
        $deadline = $this->calendar->addWorkHours($from, self::WORK_HOURS);

        return match (true) {
            $handledAt !== null => $handledAt->lessThanOrEqualTo($deadline),
            $deadline->isFuture() => null,
            default => false,
        };
    }

    /**
     * @param  list<?bool>  $outcomes
     */
    private function shareInTime(array $outcomes): ?Measure
    {
        $known = array_filter($outcomes, is_bool(...));

        return Measure::share(count(array_filter($known)), count($known));
    }
}
