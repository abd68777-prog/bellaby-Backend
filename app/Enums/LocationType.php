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

    /**
     * A warehouse holds everything, an agent products, a representative samples
     * and promotional material.
     */
    public function holds(ItemType $item): bool
    {
        return match ($this) {
            self::Warehouse => true,
            self::Agent => $item === ItemType::Product,
            self::Rep => $item !== ItemType::Product,
        };
    }
}
