<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ExpenseKind: string
{
    use HasOptions;

    case Computed = 'COMPUTED';
    case Entered = 'ENTERED';

    public function label(): string
    {
        return match ($this) {
            self::Computed => 'محسوب',
            self::Entered => 'مُدخل',
        };
    }
}
