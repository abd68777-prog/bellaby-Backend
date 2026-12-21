<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum BatchStatus: string
{
    use HasOptions;

    case Active = 'ACTIVE';
    case Suspended = 'SUSPENDED';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'فعّالة',
            self::Suspended => 'موقوفة',
        };
    }
}
