<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum AgentReturnStatus: string
{
    use HasOptions;

    case Pending = 'PENDING';
    case InTransit = 'IN_TRANSIT';
    case Rejected = 'REJECTED';
    case Received = 'RECEIVED';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'بانتظار القرار',
            self::InTransit => 'بالطريق',
            self::Rejected => 'مرفوض',
            self::Received => 'مستلم',
        };
    }
}
