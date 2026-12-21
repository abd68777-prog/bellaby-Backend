<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum VisitStatus: string
{
    use HasOptions;

    case InProgress = 'IN_PROGRESS';
    case Completed = 'COMPLETED';

    public function label(): string
    {
        return match ($this) {
            self::InProgress => 'جارية',
            self::Completed => 'مكتملة',
        };
    }
}
