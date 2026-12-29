<?php

namespace App\Support\Reports;

use App\Enums\DeductionKind;
use App\Enums\ReportColumnType;
use App\Models\Deduction;
use App\Models\MonthClosing;
use App\Support\BusinessCalendar;
use App\Support\Money;

/**
 * A month's deductions. One taken back has two lines, the second negative.
 */
final readonly class DeductionsReport
{
    public function __construct(private BusinessCalendar $calendar) {}

    public function run(string $month): ReportResult
    {
        $rows = Deduction::query()
            ->join('users', 'users.id', '=', 'deductions.user_id')
            ->where('deductions.month', $month)
            ->select('deductions.*')
            ->with('user')
            ->orderBy('users.name')
            ->orderBy('users.id')
            ->orderByRaw('COALESCE(deductions.reverses_id, deductions.id)')
            ->orderBy('deductions.id')
            ->get()
            ->map(fn (Deduction $deduction): array => [
                'employee' => $deduction->user->name,
                'department' => $deduction->user->department?->label(),
                'date' => $this->calendar->dateOf($deduction->created_at),
                'source' => $deduction->source->label(),
                'reason' => $deduction->reason,
                'amount' => $deduction->kind() === DeductionKind::Reversal
                    ? Money::of(0)->minus(Money::of($deduction->amount))
                    : Money::of($deduction->amount),
                'reverses_id' => $deduction->reverses_id,
                '_kind' => $deduction->kind(),
                '_reverses_id' => $deduction->reverses_id,
            ])
            ->all();

        return new ReportResult(
            'deductions-report',
            'تقرير الخصومات',
            $month,
            [
                new ReportColumn('employee', 'الموظف'),
                new ReportColumn('department', 'القسم'),
                new ReportColumn('date', 'التاريخ', ReportColumnType::Date),
                new ReportColumn('source', 'المصدر', ReportColumnType::Badge),
                new ReportColumn('reason', 'السبب'),
                new ReportColumn('amount', 'المبلغ', ReportColumnType::Money),
                new ReportColumn('reverses_id', 'يعكس الخصم رقم', ReportColumnType::Integer),
            ],
            array_values($rows),
            ['amount' => Money::sum(array_column($rows, 'amount'))],
            MonthClosing::isClosed($month),
        );
    }
}
