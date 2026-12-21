<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ReturnStatus: string
{
    use HasOptions;

    case Pending = 'PENDING';
    case Restocked = 'RESTOCKED';
    case Damaged = 'DAMAGED';
    case Rejected = 'REJECTED';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'بانتظار القرار',
            self::Restocked => 'أُعيد للمخزون',
            self::Damaged => 'تالف',
            self::Rejected => 'مرفوض',
        };
    }
}
