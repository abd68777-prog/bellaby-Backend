<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum Department: string
{
    use HasOptions;

    case Executive = 'EXECUTIVE';
    case Sales = 'SALES';
    case ScientificOffice = 'SCIENTIFIC_OFFICE';
    case Accounting = 'ACCOUNTING';
    case Logistics = 'LOGISTICS';
    case Monitoring = 'MONITORING';
    case Legal = 'LEGAL';
    case It = 'IT';

    public function label(): string
    {
        return match ($this) {
            self::Executive => 'الإدارة التنفيذية',
            self::Sales => 'المبيعات',
            self::ScientificOffice => 'المكتب العلمي',
            self::Accounting => 'المحاسبة',
            self::Logistics => 'اللوجستيات',
            self::Monitoring => 'المراقبة والتقييم',
            self::Legal => 'القانوني',
            self::It => 'تقنية المعلومات',
        };
    }
}
