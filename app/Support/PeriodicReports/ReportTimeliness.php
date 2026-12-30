<?php

namespace App\Support\PeriodicReports;

use App\Enums\ExecReportDecision;
use App\Models\PeriodicReport;
use App\Models\PeriodicReportVersion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Whether the mandatory reports were sent in time, and whether they had to be
 * sent again.
 */
final readonly class ReportTimeliness
{
    /**
     * Of those due in a period, by whoever had to send them. One that is not
     * due yet counts once it is sent. Only the first sending is in time or not.
     *
     * @return array<int, array{on_time: int, due: int}>
     */
    public function counts(CarbonImmutable $from, CarbonImmutable $until): array
    {
        return PeriodicReport::query()
            ->whereNotNull('mandatory_key')
            ->where('counts_in_scores', true)
            ->where('deadline_at', '>=', $from)
            ->where('deadline_at', '<', $until)
            ->where(fn (Builder $either) => $either->whereNotNull('first_submitted_at')->orWhere('deadline_at', '<', now()))
            ->toBase()
            ->selectRaw('COALESCE(first_submitted_by, author_id) AS user_id, COUNT(*) AS due, COALESCE(SUM(first_submitted_at <= deadline_at), 0) AS on_time')
            ->groupBy('user_id')
            ->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->user_id => ['on_time' => (int) $row->on_time, 'due' => (int) $row->due]])
            ->all();
    }

    /**
     * Of those approved in a period, by author: all, and those never sent back.
     *
     * @return array<int, array{at_once: int, approved: int}>
     */
    public function quality(CarbonImmutable $from, CarbonImmutable $until): array
    {
        $approvals = array_column(array_filter(ExecReportDecision::cases(), fn (ExecReportDecision $decision): bool => $decision->approves()), 'value');

        return PeriodicReportVersion::query()
            ->whereIn('decision', $approvals)
            ->where('decided_at', '>=', $from)
            ->where('decided_at', '<', $until)
            ->toBase()
            ->selectRaw('submitted_by, COUNT(*) AS approved, SUM(version = 1) AS at_once')
            ->groupBy('submitted_by')
            ->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->submitted_by => ['at_once' => (int) $row->at_once, 'approved' => (int) $row->approved]])
            ->all();
    }
}
