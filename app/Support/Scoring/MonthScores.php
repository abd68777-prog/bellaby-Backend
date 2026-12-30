<?php

namespace App\Support\Scoring;

use App\Auth\DataScope;
use App\Enums\Kpi;
use App\Enums\SystemRole;
use App\Models\ComparisonGroupSet;
use App\Models\ComparisonGroupVersion;
use App\Models\Deduction;
use App\Models\KpiWeightSet;
use App\Models\ManualRating;
use App\Models\MonthClosing;
use App\Models\MonthlyScore;
use App\Models\User;
use App\Support\BusinessCalendar;
use App\Support\Scoring\Kpis\AgentKpis;
use App\Support\Scoring\Kpis\ItKpis;
use App\Support\Scoring\Kpis\LegalKpis;
use App\Support\Scoring\Kpis\LogisticsKpis;
use App\Support\Scoring\Kpis\MonitoringKpis;
use App\Support\Scoring\Kpis\RepKpis;
use App\Support\Scoring\Kpis\RoleKpis;
use App\Support\Scoring\Kpis\SalesManagerKpis;
use App\Support\Scoring\Kpis\ScientificManagerKpis;
use App\Support\Scoring\Kpis\SharedKpis;
use App\Support\Scoring\Kpis\SupervisorKpis;
use App\Support\Scoring\Kpis\WarehouseWorkerKpis;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Everyone's scores of a month: as they were kept when it was closed, or worked
 * out now. Always of the whole company, since a score and a rank depend on the
 * others; whoever shows them limits them to what the viewer may see.
 *
 * @phpstan-import-type Measures from RoleKpis
 * @phpstan-import-type KpiRow from MonthlyScore
 */
final readonly class MonthScores
{
    /**
     * How many months an employee's own page shows.
     */
    private const int HISTORY = 6;

    /**
     * The roles with indicators of their own. The rest only have shared ones.
     */
    private const array KPIS = [
        // First: the two after it need what the representatives scored.
        'rep' => RepKpis::class,
        'supervisor' => SupervisorKpis::class,
        'scientific_manager' => ScientificManagerKpis::class,
        'sales_manager' => SalesManagerKpis::class,
        'agent' => AgentKpis::class,
        'logistics' => LogisticsKpis::class,
        'warehouse_worker' => WarehouseWorkerKpis::class,
        'monitoring' => MonitoringKpis::class,
        'legal' => LegalKpis::class,
        'it' => ItKpis::class,
    ];

    public function __construct(
        private MonthRoster $roster,
        private SharedKpis $shared,
        private BusinessCalendar $calendar,
    ) {}

    /**
     * By comparison group, the highest total first, and last those in none.
     *
     * @return Collection<int, MonthlyScore>
     */
    public function of(string $month): Collection
    {
        if (! MonthClosing::isClosed($month)) {
            return $this->workOut($month);
        }

        return $this->ordered($this->withRatings(MonthlyScore::query()->where('month', $month)->with('user')->get()));
    }

    /**
     * An employee's last months, the newest first. A month without a score of
     * theirs is left out.
     *
     * @return Collection<int, MonthlyScore>
     */
    public function historyOf(User $user): Collection
    {
        $current = CarbonImmutable::parse("{$this->calendar->currentMonth()}-01");
        $first = $current->subMonths(self::HISTORY - 1)->format('Y-m');
        $lastClosed = MonthClosing::lastClosed();
        $scores = $this->withRatings(MonthlyScore::query()
            ->whereBelongsTo($user)
            ->where('month', '>=', $first)
            ->where('month', '<=', $lastClosed ?? '')
            ->with('user')
            ->get());

        for ($at = $current, $left = self::HISTORY; $left > 0; $at = $at->subMonth(), $left--) {
            $month = $at->format('Y-m');

            if ($month <= $lastClosed || $user->created_at >= $this->calendar->endOfMonth($month)) {
                break;
            }

            // Worked out only for someone who is rated in it.
            if ($this->roster->of($month)->contains('user_id', $user->id)) {
                $scores->push($this->workOut($month)->where('user_id', $user->id)->sole());
            }
        }

        return $scores->sortByDesc('month')->values();
    }

    /**
     * Whether the viewer may see the scores of an employee. Everyone sees their
     * own.
     */
    public function areVisible(User $viewer, User $employee): bool
    {
        return $viewer->is($employee)
            || $viewer->hasAnyPermission(MonthlyScore::VIEW)
            || ($viewer->checkPermissionTo('attendance.view') && $this->repsSeenBy($viewer)->whereKey($employee->id)->exists());
    }

    /**
     * Only what the viewer may see. The rows of an open month are not in the
     * database, so it cannot limit them.
     *
     * @param  Collection<int, MonthlyScore>  $scores
     * @return Collection<int, MonthlyScore>
     */
    public function visibleTo(User $viewer, Collection $scores): Collection
    {
        if ($viewer->hasAnyPermission(MonthlyScore::VIEW)) {
            return $scores;
        }

        $repIds = $this->repsSeenBy($viewer)->pluck('users.id')->all();

        return $scores->filter(fn (MonthlyScore $score): bool => $score->role_key === SystemRole::Rep && in_array($score->user_id, $repIds, true))->values();
    }

    /**
     * Those in the scope of whoever only follows the attendance.
     *
     * @return Builder<User>
     */
    private function repsSeenBy(User $viewer): Builder
    {
        $reps = User::role(SystemRole::Rep->value);
        DataScope::of($viewer)->limitByRep($reps, 'users.id');

        return $reps;
    }

    /**
     * @return Collection<int, MonthlyScore>
     */
    private function workOut(string $month): Collection
    {
        $scores = $this->withRatings($this->roster->of($month));

        if ($scores->isEmpty()) {
            return $scores;
        }

        $period = ScoringPeriod::of($month, $this->calendar);
        $weights = KpiWeightSet::allInForce($month);
        $groups = ComparisonGroupSet::inForce($month);
        $deducted = Deduction::query()->where('month', $month)->whereNull('reverses_id')->whereDoesntHave('reversal')->distinct()->pluck('user_id');
        $shared = $this->shared->measure($period, array_values($scores->pluck('user_id')->all()), $scores->pluck('manualRating', 'user_id')->filter());
        $byRole = $scores->groupBy(fn (MonthlyScore $score): string => $score->role_key->value);
        $repTotals = [];

        foreach ([...array_keys(self::KPIS), ...$byRole->keys()->diff(array_keys(self::KPIS))] as $role) {
            $ofRole = $byRole->get($role);

            if ($ofRole === null) {
                continue;
            }

            /** @var Collection<int, User> $users */
            $users = new Collection($ofRole->map(fn (MonthlyScore $score): User => $score->user)->all());
            $own = isset(self::KPIS[$role]) ? $this->kpisOf(self::KPIS[$role])->measure($period, $users, $repTotals) : [];

            foreach ($ofRole as $score) {
                $measures = [...$shared[$score->user_id], ...$own[$score->user_id] ?? []];
                $this->fill($score, $measures, $weights->get($role)?->orderedWeights() ?? [], $groups?->groupFor($score->user_id, $score->role_key));
                $score->has_deduction = $deducted->contains($score->user_id);

                if ($score->role_key === SystemRole::Rep && $score->total !== null) {
                    $repTotals[$score->user_id] = (float) $score->total;
                }
            }
        }

        $this->rank($scores);

        return $this->ordered($scores);
    }

    /**
     * @param  class-string<RoleKpis>  $class
     */
    private function kpisOf(string $class): RoleKpis
    {
        return app($class);
    }

    /**
     * The total is out of the weights of what was measured, so that nobody loses
     * points for what there was nothing to measure by.
     *
     * @param  Measures  $measures
     * @param  array<string, int>  $weights
     */
    private function fill(MonthlyScore $score, array $measures, array $weights, ?ComparisonGroupVersion $group): void
    {
        $kpis = [];
        $points = 0.0;
        $measured = 0;

        foreach (array_filter($weights) as $key => $weight) {
            $kpi = Kpi::from($key);
            $measure = $measures[$key] ?? null;
            $kpis[] = [
                'key' => $key,
                'label' => $kpi->label(),
                'weight' => $weight,
                'raw_value' => $measure === null ? null : round($measure->raw, 2),
                'score' => $measure === null ? null : round($measure->points * $weight / 100, 2),
                'unit' => $kpi->unit()->value,
            ];

            if ($measure !== null) {
                $points += $measure->points * $weight;
                $measured += $weight;
            }
        }

        $coefficient = $score->role_key === SystemRole::Agent ? $group?->agent_coefficient : null;

        $score->fill([
            'total' => $measured > 0 ? (string) round(round($points / $measured, 2) * (float) ($coefficient ?? 1), 2) : null,
            'kpis' => $kpis,
            'comparison_group_id' => $group?->comparison_group_id,
            'comparison_group_name' => $group?->name,
            'agent_coefficient' => $coefficient,
        ]);
    }

    /**
     * Equal totals share a place, and the next one skips.
     *
     * @param  Collection<int, MonthlyScore>  $scores
     */
    private function rank(Collection $scores): void
    {
        foreach ($scores->whereNotNull('comparison_group_id')->whereNotNull('total')->groupBy('comparison_group_id') as $members) {
            $totals = $members->map(fn (MonthlyScore $score): float => (float) $score->total);

            foreach ($members as $score) {
                $score->rank = 1 + $totals->filter(fn (float $total): bool => $total > (float) $score->total)->count();
            }
        }
    }

    /**
     * @param  Collection<int, MonthlyScore>  $scores
     * @return Collection<int, MonthlyScore>
     */
    private function ordered(Collection $scores): Collection
    {
        return $scores->sortBy([
            fn (MonthlyScore $a, MonthlyScore $b): int => ($a->comparison_group_id ?? PHP_INT_MAX) <=> ($b->comparison_group_id ?? PHP_INT_MAX),
            fn (MonthlyScore $a, MonthlyScore $b): int => (float) ($b->total ?? -1) <=> (float) ($a->total ?? -1),
            fn (MonthlyScore $a, MonthlyScore $b): int => [$a->user->name, $a->user_id] <=> [$b->user->name, $b->user_id],
        ])->values();
    }

    /**
     * @param  Collection<int, MonthlyScore>  $scores
     * @return Collection<int, MonthlyScore>
     */
    private function withRatings(Collection $scores): Collection
    {
        $ratings = ManualRating::query()
            ->whereIn('user_id', $scores->pluck('user_id'))
            ->whereIn('month', $scores->pluck('month')->unique())
            ->with('rater')
            ->get()
            ->keyBy(fn (ManualRating $rating): string => "{$rating->month}:{$rating->user_id}");

        return $scores->each(fn (MonthlyScore $score) => $score->setRelation('manualRating', $ratings->get("{$score->month}:{$score->user_id}")));
    }
}
