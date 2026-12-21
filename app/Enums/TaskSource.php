<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum TaskSource: string
{
    use HasOptions;

    case Manual = 'MANUAL';
    case Plan = 'PLAN';
    case FollowUp = 'FOLLOW_UP';
    case DepartmentRequest = 'DEPARTMENT_REQUEST';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'يدوية',
            self::Plan => 'بند خطة',
            self::FollowUp => 'متابعة قرار',
            self::DepartmentRequest => 'طلب بين الأقسام',
        };
    }
}
