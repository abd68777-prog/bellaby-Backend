<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum TransferStatus: string
{
    use HasOptions;

    case InTransit = 'IN_TRANSIT';
    case Received = 'RECEIVED';
    case Cancelled = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::InTransit => 'بالطريق',
            self::Received => 'مستلم',
            self::Cancelled => 'ملغى',
        };
    }
}
