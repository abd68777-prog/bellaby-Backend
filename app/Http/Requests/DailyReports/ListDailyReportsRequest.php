<?php

namespace App\Http\Requests\DailyReports;

use App\Enums\UserType;
use App\Http\Requests\ListRequest;
use App\Models\DailyReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The query joins the sessions: a report's day and representative are theirs.
 */
class ListDailyReportsRequest extends ListRequest
{
    /**
     * @param  Builder<DailyReport>  $query
     * @return Builder<DailyReport>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();

        return $query
            ->when($filters->has('rep_id'), fn (Builder $query) => $query->where('attendance_sessions.rep_id', $filters['rep_id']))
            ->when($filters->has('from'), fn (Builder $query) => $query->where('attendance_sessions.work_date', '>=', $filters['from']))
            ->when($filters->has('to'), fn (Builder $query) => $query->where('attendance_sessions.work_date', '<=', $filters['to']))
            ->when($filters->has('rated'), fn (Builder $query) => $this->boolean('rated')
                ? $query->whereNotNull('daily_reports.rated_at')
                : $query->whereNull('daily_reports.rated_at'));
    }

    protected function sorts(): array
    {
        return [
            // Those waiting come first, the nearest deadline at the top: the
            // earlier one arrived, the sooner it is due.
            'rating_due' => fn (Builder $query) => $query
                ->orderByRaw('daily_reports.rated_at IS NOT NULL')
                ->orderByRaw('CASE WHEN daily_reports.rated_at IS NULL THEN daily_reports.received_at END')
                ->orderByDesc('daily_reports.received_at'),
            'work_date' => 'attendance_sessions.work_date',
        ];
    }

    protected function defaultSort(): string
    {
        /** @var User $viewer */
        $viewer = $this->user();

        return $viewer->type !== UserType::Rep && $viewer->checkPermissionTo(DailyReport::RATE) ? 'rating_due' : '-work_date';
    }

    protected function booleanFilters(): array
    {
        return ['rated'];
    }

    protected function filters(): array
    {
        return [
            'rep_id' => ['integer'],
            'rated' => ['boolean'],
        ];
    }
}
