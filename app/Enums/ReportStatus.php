<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ReportStatus: string
{
    use HasOptions;

    case Draft = 'DRAFT';
    case Submitted = 'SUBMITTED';
    case Reviewed = 'REVIEWED';
    case Returned = 'RETURNED';
    case Approved = 'APPROVED';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'مسودة',
            self::Submitted => 'مُرسل',
            self::Reviewed => 'روجع',
            self::Returned => 'معاد',
            self::Approved => 'معتمد',
        };
    }
}
