<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum VisitVerification: string
{
    use HasOptions;

    case Ok = 'OK';
    case Flagged = 'FLAGGED';
    case Confirmed = 'CONFIRMED';
    case Rejected = 'REJECTED';

    public function label(): string
    {
        return match ($this) {
            self::Ok => 'سليمة',
            self::Flagged => 'مشكوك فيها',
            self::Confirmed => 'مؤكدة',
            self::Rejected => 'مرفوضة',
        };
    }
}
