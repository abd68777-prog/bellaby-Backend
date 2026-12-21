<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum Responsibility: string
{
    use HasOptions;

    case Agent = 'AGENT';
    case Warehouse = 'WAREHOUSE';
    case Manufacturer = 'MANUFACTURER';
    case Other = 'OTHER';

    public function label(): string
    {
        return match ($this) {
            self::Agent => 'الوكيل',
            self::Warehouse => 'المستودع',
            self::Manufacturer => 'المصنّع',
            self::Other => 'جهة أخرى',
        };
    }
}
