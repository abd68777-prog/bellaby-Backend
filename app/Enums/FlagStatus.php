<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum FlagStatus: string
{
    use HasOptions;

    case Open = 'OPEN';
    case Cleared = 'CLEARED';
    case Confirmed = 'CONFIRMED';
    case Escalated = 'ESCALATED';
    case AutoCleared = 'AUTO_CLEARED';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'مفتوحة',
            self::Cleared => 'لا مشكلة',
            self::Confirmed => 'مؤكدة',
            self::Escalated => 'محوّلة للتحقيق',
            self::AutoCleared => 'زال سببها',
        };
    }
}
