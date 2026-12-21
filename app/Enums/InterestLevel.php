<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum InterestLevel: string
{
    use HasOptions;

    case High = 'HIGH';
    case Medium = 'MEDIUM';
    case Low = 'LOW';
    case None = 'NONE';

    public function label(): string
    {
        return match ($this) {
            self::High => 'مرتفع',
            self::Medium => 'متوسط',
            self::Low => 'منخفض',
            self::None => 'لا اهتمام',
        };
    }
}
