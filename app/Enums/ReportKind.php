<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ReportKind: string
{
    use HasOptions;

    case Daily = 'DAILY';
    case Weekly = 'WEEKLY';
    case Monthly = 'MONTHLY';
    case Quarterly = 'QUARTERLY';
    case Annual = 'ANNUAL';
    case Exceptional = 'EXCEPTIONAL';

    public function label(): string
    {
        return match ($this) {
            self::Daily => 'يومي',
            self::Weekly => 'أسبوعي',
            self::Monthly => 'شهري',
            self::Quarterly => 'ربعي',
            self::Annual => 'سنوي',
            self::Exceptional => 'استثنائي',
        };
    }
}
