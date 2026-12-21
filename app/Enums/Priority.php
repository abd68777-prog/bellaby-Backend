<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum Priority: string
{
    use HasOptions;

    case Low = 'LOW';
    case Normal = 'NORMAL';
    case High = 'HIGH';

    public function label(): string
    {
        return match ($this) {
            self::Low => 'منخفضة',
            self::Normal => 'عادية',
            self::High => 'عالية',
        };
    }
}
