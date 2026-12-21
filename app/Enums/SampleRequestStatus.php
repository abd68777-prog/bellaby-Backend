<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum SampleRequestStatus: string
{
    use HasOptions;

    case New = 'NEW';
    case Dispatched = 'DISPATCHED';
    case Rejected = 'REJECTED';
    case Cancelled = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::New => 'جديد',
            self::Dispatched => 'مصروف',
            self::Rejected => 'مرفوض',
            self::Cancelled => 'ملغى',
        };
    }
}
