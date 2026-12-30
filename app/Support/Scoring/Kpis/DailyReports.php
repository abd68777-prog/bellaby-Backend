<?php

namespace App\Support\Scoring\Kpis;

use App\Models\DailyReport;
use App\Support\Scoring\ScoringPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The daily reports of a month's days that are over, without their texts.
 */
final readonly class DailyReports
{
    /**
     * @return Collection<int, DailyReport>
     */
    public function of(ScoringPeriod $period): Collection
    {
        return DailyReport::query()
            ->whereHas('session', fn (Builder $sessions) => $sessions->whereBetween('work_date', [$period->firstDay, $period->lastFullDay]))
            ->with(['session:id,rep_id,work_date', 'syncBatch:id,skew_minutes'])
            ->get(['id', 'attendance_session_id', 'submitted_at_device', 'received_at', 'sync_batch_id', 'rating_score', 'rated_at', 'rated_within_work_hours']);
    }
}
