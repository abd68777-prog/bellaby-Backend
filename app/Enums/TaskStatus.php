<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum TaskStatus: string
{
    use HasOptions;

    case New = 'NEW';
    case InProgress = 'IN_PROGRESS';
    case Submitted = 'SUBMITTED';
    case Approved = 'APPROVED';
    case Resolved = 'RESOLVED';

    public function label(): string
    {
        return match ($this) {
            self::New => 'جديدة',
            self::InProgress => 'قيد التنفيذ',
            self::Submitted => 'مُسلَّمة',
            self::Approved => 'مقبولة',
            self::Resolved => 'مغلقة بقرار',
        };
    }
}
