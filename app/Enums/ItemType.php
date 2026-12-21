<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ItemType: string
{
    use HasOptions;

    case Product = 'PRODUCT';
    case Sample = 'SAMPLE';
    case Promo = 'PROMO';

    public function label(): string
    {
        return match ($this) {
            self::Product => 'منتج',
            self::Sample => 'عينة',
            self::Promo => 'مادة دعائية',
        };
    }
}
