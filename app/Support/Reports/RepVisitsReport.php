<?php

namespace App\Support\Reports;

use App\Enums\ReportColumnType;
use App\Enums\VisitVerification;
use App\Models\User;

/**
 * How many visits each representative made.
 */
final readonly class RepVisitsReport implements Report
{
    public function key(): string
    {
        return 'rep-visits';
    }

    public function title(): string
    {
        return 'زيارات المندوبين';
    }

    public function filters(): array
    {
        return ['from', 'to', 'rep_id', 'governorate_id'];
    }

    public function permissions(): array
    {
        return ['visits.view', 'visits.decide'];
    }

    public function run(User $viewer, ReportCriteria $criteria): ReportResult
    {
        $visits = CountedVisits::of($viewer, $criteria);

        $rows = (clone $visits)
            ->join('users', 'users.id', '=', 'visits.rep_id')
            ->toBase()
            ->groupBy('users.id', 'users.name')
            ->orderBy('users.name')
            ->orderBy('users.id')
            ->select(['users.name as rep'])
            ->selectRaw('COUNT(*) AS visits')
            ->selectRaw('COALESCE(SUM(visits.met), 0) AS met')
            ->selectRaw('SUM(visits.verification_status = ?) AS confirmed', [VisitVerification::Confirmed->value])
            ->selectRaw('SUM(visits.verification_status = ?) AS flagged', [VisitVerification::Flagged->value])
            ->selectRaw('COUNT(DISTINCT visits.visit_point_id) AS points')
            ->get()
            ->map(fn (object $row): array => [
                'rep' => $row->rep,
                'visits' => (int) $row->visits,
                'met' => (int) $row->met,
                'confirmed' => (int) $row->confirmed,
                'flagged' => (int) $row->flagged,
                'points' => (int) $row->points,
            ])
            ->all();

        return new ReportResult(
            $this->key(),
            $this->title(),
            $criteria->periodLabel(),
            [
                new ReportColumn('rep', 'المندوب'),
                new ReportColumn('visits', 'الزيارات', ReportColumnType::Integer),
                new ReportColumn('met', 'تمت المقابلة', ReportColumnType::Integer),
                new ReportColumn('confirmed', 'مؤكدة', ReportColumnType::Integer),
                new ReportColumn('flagged', 'مشكوك فيها', ReportColumnType::Integer),
                new ReportColumn('points', 'الجهات المختلفة', ReportColumnType::Integer),
            ],
            array_values($rows),
            [
                'visits' => array_sum(array_column($rows, 'visits')),
                'met' => array_sum(array_column($rows, 'met')),
                'confirmed' => array_sum(array_column($rows, 'confirmed')),
                'flagged' => array_sum(array_column($rows, 'flagged')),
                // Two representatives may visit the same point.
                'points' => $visits->distinct()->count('visits.visit_point_id'),
            ],
        );
    }
}
