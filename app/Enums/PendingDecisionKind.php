<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * The contract's `PendingDecision.kind`.
 */
enum PendingDecisionKind: string
{
    use HasOptions;

    case PeriodicReport = 'PERIODIC_REPORT';
    case DeliveryCancel = 'DELIVERY_CANCEL';
    case DeliveryWriteOff = 'DELIVERY_WRITE_OFF';
    case OverdueTask = 'OVERDUE_TASK';
    case StockCount = 'STOCK_COUNT';
    case DamageReport = 'DAMAGE_REPORT';
    case CustomerReturn = 'CUSTOMER_RETURN';
    case AgentReturn = 'AGENT_RETURN';
    case BatchUnsuspend = 'BATCH_UNSUSPEND';
    case PlanRevision = 'PLAN_REVISION';
    case Investigation = 'INVESTIGATION';
    case Dispute = 'DISPUTE';
    case EmployeeOfMonth = 'EMPLOYEE_OF_MONTH';
    case ManualRating = 'MANUAL_RATING';
    case Leave = 'LEAVE';
    case PlanItemTask = 'PLAN_ITEM_TASK';
    case DeviceChange = 'DEVICE_CHANGE';
    case SecurityEvent = 'SECURITY_EVENT';

    public function label(): string
    {
        return match ($this) {
            self::PeriodicReport => 'تقرير دوري',
            self::DeliveryCancel => 'إلغاء تسليم',
            self::DeliveryWriteOff => 'شطب تسليم',
            self::OverdueTask => 'مهمة متأخرة',
            self::StockCount => 'اعتماد جرد',
            self::DamageReport => 'تقرير تالف',
            self::CustomerReturn => 'مرتجع صيدلية',
            self::AgentReturn => 'إرجاع وكيل',
            self::BatchUnsuspend => 'فك إيقاف دفعة',
            self::PlanRevision => 'تعديل خطة',
            self::Investigation => 'ملف تحقيق',
            self::Dispute => 'نزاع',
            self::EmployeeOfMonth => 'موظف الشهر',
            self::ManualRating => 'تقييم يدوي',
            self::Leave => 'إجازة',
            self::PlanItemTask => 'مهمة بند خطة لرئيس قسم',
            self::DeviceChange => 'طلب تغيير جهاز',
            self::SecurityEvent => 'محاولة غير مصرّحة',
        };
    }
}
