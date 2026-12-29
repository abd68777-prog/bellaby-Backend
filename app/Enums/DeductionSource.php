<?php

namespace App\Enums;

/**
 * What a deduction is for.
 */
enum DeductionSource: string
{
    case Task = 'TASK';
    case Attendance = 'ATTENDANCE';
    case Investigation = 'INVESTIGATION';
    case Other = 'OTHER';

    public function label(): string
    {
        return match ($this) {
            self::Task => 'مهمة',
            self::Attendance => 'دوام',
            self::Investigation => 'تحقيق',
            self::Other => 'أخرى',
        };
    }
}
