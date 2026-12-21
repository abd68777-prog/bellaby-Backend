<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum RegionClass: string
{
    use HasOptions;

    case A = 'A';
    case B = 'B';
    case C = 'C';
    case D = 'D';

    public function label(): string
    {
        return match ($this) {
            self::A => 'استراتيجية',
            self::B => 'نمو',
            self::C => 'اختبار',
            self::D => 'غير اقتصادية حاليًا',
        };
    }
}
