<?php

namespace App\Support\Scoring\Kpis;

use App\Enums\FlagStatus;
use App\Enums\Kpi;
use App\Models\Flag;
use App\Support\BusinessCalendar;
use App\Support\Scoring\Measure;
use App\Support\Scoring\ScoringPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The handling of the flags, the same for everyone in monitoring. One whose
 * cause went away by itself counts nowhere: nobody worked on it.
 */
final readonly class MonitoringKpis implements RoleKpis
{
    /**
     * The work hours there are to handle one.
     */
    private const int WORK_HOURS = 72;

    public function __construct(private BusinessCalendar $calendar) {}

    public function measure(ScoringPeriod $period, Collection $users, array $repTotals): array
    {
        return array_fill_keys($users->modelKeys(), [
            Kpi::FlagHandlingSpeed->value => $this->speed($period),
            Kpi::FlagClosingRate->value => $this->closingRate($period),
            Kpi::FewerRepeatedErrors->value => $this->fewerErrors($period),
        ]);
    }

    /**
     * Full points within the time there is, and less in proportion after it:
     * twice the time is worth half.
     */
    private function speed(ScoringPeriod $period): ?Measure
    {
        $hours = Flag::query()
            ->whereNotNull('closed_by')
            ->where('closed_at', '>=', $period->start)
            ->where('closed_at', '<', $period->end)
            ->get(['id', 'created_at', 'closed_at', 'closed_by'])
            ->map(fn (Flag $flag): float => (float) $flag->handlingWorkHours());

        if ($hours->isEmpty()) {
            return null;
        }

        $average = (float) $hours->avg();

        return new Measure($average, $average > 0 ? self::WORK_HOURS / $average * 100 : 100);
    }

    /**
     * Of those raised in the month, without the ones there is still time for.
     */
    private function closingRate(ScoringPeriod $period): ?Measure
    {
        $counts = Flag::query()
            ->where('status', '!=', FlagStatus::AutoCleared)
            ->where('created_at', '>=', $period->start)
            ->where('created_at', '<', $period->end)
            ->where(fn (Builder $flags) => $flags->where('status', '!=', FlagStatus::Open)->orWhere('due_at', '<', now()))
            ->toBase()
            ->selectRaw('COUNT(*) AS raised, COALESCE(SUM(status != ?), 0) AS closed', [FlagStatus::Open->value])
            ->first();

        return Measure::share((int) $counts?->closed, (int) $counts?->raised);
    }

    /**
     * Of the people with errors the month before, how many had fewer.
     */
    private function fewerErrors(ScoringPeriod $period): ?Measure
    {
        $before = $this->errorsByPerson($this->calendar->startOfMonth($period->previousMonth()), $period->start);
        $since = $this->errorsByPerson($period->start, $period->end);
        $improved = array_filter($before, fn (int $errors, int $userId): bool => ($since[$userId] ?? 0) < $errors, ARRAY_FILTER_USE_BOTH);

        return Measure::share(count($improved), count($before));
    }

    /**
     * The flags recorded as a problem or sent to an investigation.
     *
     * @return array<int, int> By the id of whom they are about.
     */
    private function errorsByPerson(CarbonImmutable $from, CarbonImmutable $until): array
    {
        return Flag::query()
            ->whereIn('status', [FlagStatus::Confirmed, FlagStatus::Escalated])
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $until)
            ->toBase()
            ->groupBy('subject_user_id')
            ->selectRaw('subject_user_id, COUNT(*) AS errors')
            ->pluck('errors', 'subject_user_id')
            ->map(fn (mixed $errors): int => (int) $errors)
            ->all();
    }
}
