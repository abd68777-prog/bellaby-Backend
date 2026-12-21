<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum Classification: string
{
    use HasOptions;

    case UnintentionalError = 'UNINTENTIONAL_ERROR';
    case Negligence = 'NEGLIGENCE';
    case RepeatedNegligence = 'REPEATED_NEGLIGENCE';
    case DeliberateViolation = 'DELIBERATE_VIOLATION';
    case Fraud = 'FRAUD';

    public function label(): string
    {
        return match ($this) {
            self::UnintentionalError => 'خطأ غير مقصود',
            self::Negligence => 'إهمال',
            self::RepeatedNegligence => 'إهمال متكرر',
            self::DeliberateViolation => 'مخالفة متعمدة',
            self::Fraud => 'احتيال',
        };
    }
}
