<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum LocationType: string
{
    use HasOptions;

    case Warehouse = 'WAREHOUSE';
    case Agent = 'AGENT';
    case Rep = 'REP';

    public function label(): string
    {
        return match ($this) {
            self::Warehouse => 'مستودع',
            self::Agent => 'وكيل',
            self::Rep => 'مندوب',
        };
    }
}
