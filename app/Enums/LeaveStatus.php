<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum LeaveStatus: string
{
    use HasOptions;

    case Pending = 'PENDING';
    case Approved = 'APPROVED';
    case Rejected = 'REJECTED';
    case Cancelled = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'معلّقة',
            self::Approved => 'معتمدة',
            self::Rejected => 'مرفوضة',
            self::Cancelled => 'ملغاة',
        };
    }
}
