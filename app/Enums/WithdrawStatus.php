<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum WithdrawStatus: string
{
    use HasOptions;

    case Requested = 'REQUESTED';
    case HandedOver = 'HANDED_OVER';
    case Cancelled = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'مطلوب',
            self::HandedOver => 'مُسلَّم',
            self::Cancelled => 'ملغى',
        };
    }
}
