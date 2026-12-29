<?php

namespace App\Http\Requests\Attendance;

use App\Enums\CloseSource;
use App\Enums\DayStatus;
use App\Enums\SettingGroup;
use App\Http\Requests\ListRequest;
use App\Models\AttendanceSession;
use App\Models\Setting;
use App\Support\BusinessCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * The attendance list. Its order is fixed, and its period is of work dates.
 */
class ListAttendanceRequest extends ListRequest
{
    private const string WITH_ABSENCES = 'with_absences';

    /**
     * Whether rows of absence belong in the answer: the view asks for them, or
     * the status filter does. No absence has a close source.
     */
    public function wantsAbsences(): bool
    {
        $statuses = $this->statuses();

        if ($this->safe()->has('close_source')) {
            return false;
        }

        if ($statuses !== []) {
            return in_array(DayStatus::Absent, $statuses, true);
        }

        return $this->validated('view') === self::WITH_ABSENCES;
    }

    /**
     * The period of work dates. With absences it starts, when the client names
     * no start, at the first of the month it ends in.
     *
     * @return array{?string, ?string}
     */
    public function period(): array
    {
        $from = $this->validated('from');
        $to = $this->validated('to');

        if ($from === null && $this->wantsAbsences()) {
            $from = substr($to ?? app(BusinessCalendar::class)->today(), 0, 7).'-01';
        }

        return [$from, $to];
    }

    /**
     * @param  Builder<AttendanceSession>  $query
     * @return Builder<AttendanceSession>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();
        $statuses = $this->statuses();
        [$from, $to] = $this->period();

        return $query
            ->when($from !== null, fn (Builder $query) => $query->where('attendance_sessions.work_date', '>=', $from))
            ->when($to !== null, fn (Builder $query) => $query->where('attendance_sessions.work_date', '<=', $to))
            ->when($filters->has('rep_id'), fn (Builder $query) => $query->where('attendance_sessions.rep_id', $filters['rep_id']))
            ->when($filters->has('close_source'), fn (Builder $query) => $query->where('close_source', $filters['close_source']))
            ->when($filters->has('governorate_id'), fn (Builder $query) => $query->whereHas('rep.governorates', fn (Builder $governorates) => $governorates->whereKey($filters['governorate_id'])))
            ->when($statuses !== [], fn (Builder $query) => $this->withStatus($query, $statuses));
    }

    protected function sorts(): array
    {
        return [];
    }

    protected function defaultSort(): string
    {
        return '-work_date';
    }

    protected function listFilters(): array
    {
        return ['status'];
    }

    protected function filters(): array
    {
        return [
            'rep_id' => ['integer'],
            'governorate_id' => ['integer'],
            'close_source' => [Rule::enum(CloseSource::class)],
            'view' => [Rule::in(['sessions', self::WITH_ABSENCES])],
            'status' => ['array'],
            'status.*' => [Rule::enum(DayStatus::class)],
        ];
    }

    /**
     * @return list<DayStatus>
     */
    private function statuses(): array
    {
        return array_map(DayStatus::from(...), array_values($this->validated('status') ?? []));
    }

    /**
     * The sessions that count as any of these, in the order that
     * `AttendanceSession::dayStatus()` decides it. An absence has no session.
     *
     * @param  Builder<AttendanceSession>  $query
     * @param  list<DayStatus>  $statuses
     */
    private function withStatus(Builder $query, array $statuses): void
    {
        $required = (int) Setting::valuesOf(SettingGroup::General)['workday_hours'] * 60;
        // Ended on a work day, by the representative.
        $measured = fn (Builder $ended, string $comparison) => $ended
            ->whereNotNull('ended_at')
            ->where('is_holiday', false)
            ->where(fn (Builder $source) => $source->whereNull('close_source')->orWhere('close_source', '!=', CloseSource::Auto))
            ->whereRaw("TIMESTAMPDIFF(MINUTE, started_at, ended_at) {$comparison} ?", [$required]);

        $query->where(function (Builder $any) use ($statuses, $measured): void {
            $any->whereRaw('1 = 0');

            foreach ($statuses as $status) {
                match ($status) {
                    DayStatus::Open => $any->orWhereNull('ended_at'),
                    DayStatus::Holiday => $any->orWhere(fn (Builder $ended) => $ended->whereNotNull('ended_at')->where('is_holiday', true)),
                    DayStatus::AutoClosed => $any->orWhere(fn (Builder $ended) => $ended->whereNotNull('ended_at')->where('is_holiday', false)->where('close_source', CloseSource::Auto)),
                    DayStatus::FullDay => $any->orWhere(fn (Builder $ended) => $measured($ended, '>=')),
                    DayStatus::ShortDay => $any->orWhere(fn (Builder $ended) => $measured($ended, '<')),
                    DayStatus::Absent => null,
                };
            }
        });
    }
}
