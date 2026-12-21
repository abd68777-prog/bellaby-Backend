<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum CloseSource: string
{
    use HasOptions;

    case Manual = 'MANUAL';
    case Auto = 'AUTO';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'يدوي',
            self::Auto => 'آلي',
        };
    }
}
