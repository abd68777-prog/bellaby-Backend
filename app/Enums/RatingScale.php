<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum RatingScale: string
{
    use HasOptions;

    case Excellent = '100';
    case VeryGood = '80';
    case Good = '60';
    case Acceptable = '40';
    case Weak = '20';

    public function label(): string
    {
        return match ($this) {
            self::Excellent => 'ممتاز',
            self::VeryGood => 'جيد جدًا',
            self::Good => 'جيد',
            self::Acceptable => 'مقبول',
            self::Weak => 'ضعيف',
        };
    }
}
