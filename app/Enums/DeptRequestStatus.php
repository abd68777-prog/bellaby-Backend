<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum DeptRequestStatus: string
{
    use HasOptions;

    case Open = 'OPEN';
    case InProgress = 'IN_PROGRESS';
    case Done = 'DONE';
    case Rejected = 'REJECTED';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'مفتوح',
            self::InProgress => 'قيد التنفيذ',
            self::Done => 'منجز',
            self::Rejected => 'مرفوض',
        };
    }
}
