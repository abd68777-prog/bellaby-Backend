<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum StockMovementKind: string
{
    use HasOptions;

    case Receipt = 'RECEIPT';
    case Transfer = 'TRANSFER';
    case Delivery = 'DELIVERY';
    case VisitDistribution = 'VISIT_DISTRIBUTION';
    case CustomerReturn = 'CUSTOMER_RETURN';
    case AgentReturn = 'AGENT_RETURN';
    case Withdraw = 'WITHDRAW';
    case Damage = 'DAMAGE';
    case CountAdjustment = 'COUNT_ADJUSTMENT';
    case Discrepancy = 'DISCREPANCY';
    case Reversal = 'REVERSAL';

    public function label(): string
    {
        return match ($this) {
            self::Receipt => 'إدخال بضاعة',
            self::Transfer => 'صرف',
            self::Delivery => 'تسليم لعميل',
            self::VisitDistribution => 'توزيع زيارة',
            self::CustomerReturn => 'مرتجع صيدلية',
            self::AgentReturn => 'إرجاع وكيل',
            self::Withdraw => 'سحب من مندوب',
            self::Damage => 'تالف',
            self::CountAdjustment => 'تسوية جرد',
            self::Discrepancy => 'فرق مخزون',
            self::Reversal => 'عكس',
        };
    }
}
