<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum TargetType: string
{
    use HasOptions;

    case Visits = 'VISITS';
    case Category = 'CATEGORY';
    case Product = 'PRODUCT';
    case Sales = 'SALES';
    case SalesItem = 'SALES_ITEM';

    public function label(): string
    {
        return match ($this) {
            self::Visits => 'زيارات',
            self::Category => 'فئة',
            self::Product => 'منتج',
            self::Sales => 'مبيعات',
            self::SalesItem => 'مبيعات منتج',
        };
    }
}
