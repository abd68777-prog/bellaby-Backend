<?php

namespace App\Support\Reports;

use App\Enums\ReportColumnType;
use App\Models\User;

/**
 * What each representative handed out of each sample and promotional material.
 * It leaves the cost out: many who follow visits may not see it.
 */
final readonly class SampleDistributionReport implements Report
{
    public function key(): string
    {
        return 'sample-distribution';
    }

    public function title(): string
    {
        return 'توزيع العينات';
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
        $lines = CountedVisits::of($viewer, $criteria)->join('visit_items', 'visit_items.visit_id', '=', 'visits.id');

        $rows = (clone $lines)
            ->join('users', 'users.id', '=', 'visits.rep_id')
            ->join('items', 'items.id', '=', 'visit_items.item_id')
            ->toBase()
            ->groupBy('users.id', 'users.name', 'items.id', 'items.name')
            ->orderBy('users.name')
            ->orderBy('users.id')
            ->orderBy('items.name')
            ->orderBy('items.id')
            ->select(['users.name as rep', 'items.name as item'])
            ->selectRaw('SUM(visit_items.quantity) AS quantity')
            ->selectRaw('COUNT(DISTINCT visits.id) AS visits')
            ->get()
            ->map(fn (object $row): array => [
                'rep' => $row->rep,
                'item' => $row->item,
                'quantity' => (int) $row->quantity,
                'visits' => (int) $row->visits,
            ])
            ->all();

        return new ReportResult(
            $this->key(),
            $this->title(),
            $criteria->periodLabel(),
            [
                new ReportColumn('rep', 'المندوب'),
                new ReportColumn('item', 'الصنف'),
                new ReportColumn('quantity', 'الكمية', ReportColumnType::Integer),
                new ReportColumn('visits', 'الزيارات', ReportColumnType::Integer),
            ],
            array_values($rows),
            [
                'quantity' => array_sum(array_column($rows, 'quantity')),
                // A visit may hand out several items.
                'visits' => $lines->distinct()->count('visits.id'),
            ],
        );
    }
}
