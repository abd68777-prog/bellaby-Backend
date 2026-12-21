<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ScoreStatus: string
{
    use HasOptions;

    case Provisional = 'PROVISIONAL';
    case Final = 'FINAL';

    public function label(): string
    {
        return match ($this) {
            self::Provisional => 'مبدئي',
            self::Final => 'نهائي',
        };
    }
}
