<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum StockCountStatus: string
{
    use HasOptions;

    case InProgress = 'IN_PROGRESS';
    case Submitted = 'SUBMITTED';
    case Approved = 'APPROVED';
    case Cancelled = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::InProgress => 'قيد العدّ',
            self::Submitted => 'بانتظار الاعتماد',
            self::Approved => 'معتمد',
            self::Cancelled => 'ملغى',
        };
    }
}
