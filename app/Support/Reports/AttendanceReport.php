<?php

namespace App\Support\Reports;

use App\Auth\DataScope;
use App\Enums\CloseSource;
use App\Enums\ReportColumnType;
use App\Enums\SettingGroup;
use App\Models\AttendanceSession;
use App\Models\MonthClosing;
use App\Models\Setting;
use App\Models\User;
use App\Support\AttendanceRows;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * A month's work days of each representative, up to yesterday. A work day is
 * worked, on leave or missed, so the three always add up. Work on a day off
 * does not count, and a leave day that was worked is a worked one.
 */
final readonly class AttendanceReport
{
    private const array COUNTS = [
        'work_days' => 'أيام العمل',
        'present_days' => 'أيام الحضور',
        'absences' => 'الغياب',
        'short_days' => 'دوام ناقص',
        'leave_days' => 'أيام الإجازة',
        'auto_closed' => 'إغلاق آلي',
    ];

    public function __construct(
        private AttendanceRows $attendance,
        private BusinessCalendar $calendar,
    ) {}

    public function run(User $viewer, string $month): ReportResult
    {
        $from = "{$month}-01";
        $to = CarbonImmutable::parse($from)->endOfMonth()->toDateString();

        $absences = $this->daysByRep($this->attendance->absences($viewer, $from, $to));
        $leaves = $this->daysByRep($this->attendance->leaveDays($viewer, $from, $to));
        $worked = $this->workedDaysByRep($viewer, $from, $to);

        $rows = User::query()
            ->orderBy('name')
            ->orderBy('id')
            ->findMany(array_keys($absences + $leaves + $worked), ['id', 'name', 'department'])
            ->map(function (User $rep) use ($absences, $leaves, $worked): array {
                $absent = $absences[$rep->id] ?? 0;
                $onLeave = $leaves[$rep->id] ?? 0;
                $days = $worked[$rep->id] ?? ['present' => 0, 'short' => 0, 'auto_closed' => 0];

                return [
                    'employee' => $rep->name,
                    'department' => $rep->department?->label(),
                    'work_days' => $days['present'] + $absent + $onLeave,
                    'present_days' => $days['present'],
                    'absences' => $absent,
                    'short_days' => $days['short'],
                    'leave_days' => $onLeave,
                    'auto_closed' => $days['auto_closed'],
                ];
            })
            ->all();

        return new ReportResult(
            'attendance-report',
            'تقرير الدوام',
            $month,
            [
                new ReportColumn('employee', 'الموظف'),
                new ReportColumn('department', 'القسم'),
                ...array_map(
                    fn (string $key, string $label): ReportColumn => new ReportColumn($key, $label, ReportColumnType::Integer),
                    array_keys(self::COUNTS),
                    self::COUNTS,
                ),
            ],
            array_values($rows),
            array_combine(array_keys(self::COUNTS), array_map(fn (string $key): int => (int) array_sum(array_column($rows, $key)), array_keys(self::COUNTS))),
            MonthClosing::isClosed($month),
        );
    }

    /**
     * @return array<int, int> By the representative's id.
     */
    private function daysByRep(?QueryBuilder $days): array
    {
        if ($days === null) {
            return [];
        }

        return DB::query()->fromSub($days, 'rep_days')
            ->groupBy('rep_id')
            ->selectRaw('rep_id, COUNT(*) AS days')
            ->pluck('days', 'rep_id')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }

    /**
     * The work days that are over. The calendar decides, as for the absences,
     * and not what a session recorded: a holiday may be added on its own day,
     * after work began.
     *
     * @return list<string> Y-m-d
     */
    private function workDays(string $from, string $to): array
    {
        $days = [];

        for ($day = CarbonImmutable::parse($from); $day->toDateString() <= $to && $day->toDateString() < $this->calendar->today(); $day = $day->addDay()) {
            if (! $this->calendar->isDayOff($day->toDateString())) {
                $days[] = $day->toDateString();
            }
        }

        return $days;
    }

    /**
     * A day may hold several sessions: it counts once and its hours add up, as
     * for `App\Jobs\FlagAttendance`. The length of a day that the system closed
     * is not known, so that one is never short.
     *
     * @return array<int, array{present: int, short: int, auto_closed: int}> By the representative's id.
     */
    private function workedDaysByRep(User $viewer, string $from, string $to): array
    {
        $requiredMinutes = (int) Setting::valuesOf(SettingGroup::General)['workday_hours'] * 60;
        $sessions = AttendanceSession::query()
            ->whereIn('work_date', $this->workDays($from, $to))
            ->groupBy('rep_id', 'work_date')
            ->selectRaw(
                'rep_id, work_date, MAX(close_source <=> ?) AS auto_closed, MAX(ended_at IS NULL) AS still_open, SUM(TIMESTAMPDIFF(MINUTE, started_at, ended_at)) AS minutes',
                [CloseSource::Auto->value],
            );
        DataScope::of($viewer)->limitByRep($sessions, 'attendance_sessions.rep_id');

        return DB::query()->fromSub($sessions, 'worked_days')
            ->groupBy('rep_id')
            ->selectRaw(
                'rep_id, COUNT(*) AS present, SUM(auto_closed = 0 AND still_open = 0 AND minutes < ?) AS short, SUM(auto_closed) AS auto_closed',
                [$requiredMinutes],
            )
            ->get()
            ->mapWithKeys(fn (object $rep): array => [(int) $rep->rep_id => [
                'present' => (int) $rep->present,
                'short' => (int) $rep->short,
                'auto_closed' => (int) $rep->auto_closed,
            ]])
            ->all();
    }
}
