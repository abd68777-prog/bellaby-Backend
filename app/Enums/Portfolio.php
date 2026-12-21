<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum Portfolio: string
{
    use HasOptions;

    case Core = 'CORE';
    case Growth = 'GROWTH';
    case Trial = 'TRIAL';

    public function label(): string
    {
        return match ($this) {
            self::Core => 'أساسي',
            self::Growth => 'نمو',
            self::Trial => 'تجريبي',
        };
    }
}
