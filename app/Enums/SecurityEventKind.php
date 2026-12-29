<?php

namespace App\Enums;

enum SecurityEventKind: string
{
    case UnboundDevice = 'UNBOUND_DEVICE';
    case UnknownEmail = 'UNKNOWN_EMAIL';
    case BlockedAttempt = 'BLOCKED_ATTEMPT';

    public function label(): string
    {
        return match ($this) {
            self::UnboundDevice => 'جهاز غير مربوط',
            self::UnknownEmail => 'بريد غير مضاف',
            self::BlockedAttempt => 'محاولة محظورة',
        };
    }
}
