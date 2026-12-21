<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum VisitEndSource: string
{
    use HasOptions;

    case Manual = 'MANUAL';
    case AutoDevice = 'AUTO_DEVICE';
    case NextVisit = 'NEXT_VISIT';
    case AutoServer = 'AUTO_SERVER';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'إنهاء يدوي',
            self::AutoDevice => 'إغلاق آلي (الجهاز)',
            self::NextVisit => 'ببدء زيارة أخرى',
            self::AutoServer => 'إغلاق آلي (الخادم)',
        };
    }
}
