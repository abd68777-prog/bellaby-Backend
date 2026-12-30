<?php

namespace App\Support\PeriodicReports;

use App\Actions\SavePlan;
use App\Enums\Department;
use App\Exceptions\ApiException;
use App\Models\MonthlyPlan;
use App\Models\PeriodicReport;
use App\Models\PlanRow;
use App\Models\PlanTarget;
use Illuminate\Database\Eloquent\Collection;

/**
 * The targets a monthly report sets for the month after: the rows of its own
 * month's plan, with other numbers where the head wrote them, and new ones.
 */
final readonly class NextTargets
{
    private const string FIELD = 'next_period_targets';

    public function __construct(private SavePlan $plans) {}

    /**
     * With a zero for each row that is not carried over.
     *
     * @return list<array{row: PlanRow, target: string}> With `PlanRow::RELATIONS`.
     */
    public function of(PeriodicReport $report): array
    {
        if (! $report->setsPlan()) {
            return [];
        }

        $changed = $report->content['changed_targets'] ?? [];
        $lines = array_values($this->ready($report)
            ->map(fn (PlanTarget $target): array => ['row' => $target->row, 'target' => $changed[$target->plan_row_id] ?? $target->target])
            ->all());

        foreach ($report->content['added_targets'] ?? [] as $added) {
            $lines[] = ['row' => new PlanRow(array_intersect_key($added, array_flip(['metric', ...PlanRow::DIMENSIONS]))), 'target' => (string) $added['target']];
        }

        (new Collection(array_column($lines, 'row')))->loadMissing(PlanRow::RELATIONS);

        return $lines;
    }

    /**
     * What was written, as the report keeps it. The rows without an id take the
     * place of those added before.
     *
     * @param  array<int, array<string, mixed>>  $targets  Of the shape in `PlanTargetRules`.
     * @return array{changed_targets: array<int, string>, added_targets: list<array<string, mixed>>}
     *
     * @throws ApiException When they do not make a plan.
     */
    public function keep(PeriodicReport $report, array $targets): array
    {
        $ready = $this->ready($report);
        $added = [];
        $planned = $ready->map(fn (PlanTarget $target): string => $target->target)->all();

        foreach ($ready as $target) {
            $target->target = $report->content['changed_targets'][$target->plan_row_id] ?? $target->target;
        }

        $lines = $this->plans->merge($this->planOf($report->department), $targets, $ready->all(), self::FIELD);

        $changed = [];

        foreach ($lines as ['row' => $row, 'target' => $target]) {
            if ($row->exists && $target !== $planned[$row->id]) {
                $changed[$row->id] = $target;
            } elseif (! $row->exists) {
                $added[] = ['metric' => $row->metric->value, ...$row->only(PlanRow::DIMENSIONS), 'target' => $target];
            }
        }

        return ['changed_targets' => $changed, 'added_targets' => $added];
    }

    /**
     * The rows of the plan in force, but those that can no longer be planned.
     *
     * @return Collection<int, PlanTarget> By the row's id.
     */
    private function ready(PeriodicReport $report): Collection
    {
        $targets = MonthlyPlan::findFor($report->department, $report->month())?->load(['current.standingTargets.row' => fn ($rows) => $rows->with(['agent', 'item'])])
            ->current->standingTargets ?? new Collection;

        return $targets
            ->filter(fn (PlanTarget $target): bool => ($target->row->agent->is_active ?? true) && ($target->row->item->is_active ?? true))
            ->keyBy('plan_row_id');
    }

    private function planOf(Department $department): MonthlyPlan
    {
        return new MonthlyPlan(['department' => $department]);
    }
}
