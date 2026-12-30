<?php

namespace App\Support\Reports;

use App\Enums\ReportColumnType;
use App\Models\MonthClosing;
use App\Models\User;
use App\Support\AttendanceRows;
use App\Support\WorkedDays;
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
        private WorkedDays $workedDays,
    ) {}

    public function run(User $viewer, string $month): ReportResult
    {
        $from = "{$month}-01";
        $to = CarbonImmutable::parse($from)->endOfMonth()->toDateString();

        $absences = $this->daysByRep($this->attendance->absences($viewer, $from, $to));
        $leaves = $this->daysByRep($this->attendance->leaveDays($viewer, $from, $to));
        $worked = $this->workedDays->byRep($viewer, $from, $to);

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
}
