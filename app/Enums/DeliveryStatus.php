<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum DeliveryStatus: string
{
    use HasOptions;

    case Unpaid = 'UNPAID';
    case Paid = 'PAID';
    case ApprovalPending = 'APPROVAL_PENDING';
    case Cancelled = 'CANCELLED';
    case WrittenOff = 'WRITTEN_OFF';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'غير مسدد',
            self::Paid => 'مسدد',
            self::ApprovalPending => 'بانتظار الاعتماد',
            self::Cancelled => 'ملغى',
            self::WrittenOff => 'مشطوب',
        };
    }
}
