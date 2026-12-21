<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * What an audit record is about: the `entity_type` values of GET /audit-logs/actions.
 */
enum AuditEntity: string
{
    use HasOptions;

    case User = 'user';
    case Role = 'role';
    case Device = 'device';
    case DeviceChangeRequest = 'device_change_request';
    case SecurityEvent = 'security_event';
    case Block = 'block';
    case Delegation = 'delegation';
    case Setting = 'setting';
    case AppVersion = 'app_version';
    case SiteSetting = 'site_setting';
    case ListValue = 'list_value';
    case Region = 'region';
    case Governorate = 'governorate';
    case Holiday = 'holiday';
    case KpiWeight = 'kpi_weight';
    case ComparisonGroup = 'comparison_group';
    case Item = 'item';
    case ItemPrice = 'item_price';
    case UnitCost = 'unit_cost';
    case Batch = 'batch';
    case Location = 'location';
    case StockReceipt = 'stock_receipt';
    case Transfer = 'transfer';
    case SampleRequest = 'sample_request';
    case WithdrawRequest = 'withdraw_request';
    case StockCount = 'stock_count';
    case DamageReport = 'damage_report';
    case Agent = 'agent';
    case Customer = 'customer';
    case Delivery = 'delivery';
    case CustomerReturn = 'customer_return';
    case AgentReturn = 'agent_return';
    case VisitPoint = 'visit_point';
    case Visit = 'visit';
    case DailyReport = 'daily_report';
    case ManagerVisit = 'manager_visit';
    case Leave = 'leave';
    case QaFlag = 'qa_flag';
    case Investigation = 'investigation';
    case Task = 'task';
    case TaskSubmission = 'task_submission';
    case Deduction = 'deduction';
    case DepartmentRequest = 'department_request';
    case PeriodicReport = 'periodic_report';
    case PlanRevision = 'plan_revision';
    case ManualRating = 'manual_rating';
    case MonthClosing = 'month_closing';
    case MonthWinner = 'month_winner';
    case ExpenseCategory = 'expense_category';
    case Budget = 'budget';
    case Expense = 'expense';
    case LegalDocument = 'legal_document';
    case Dispute = 'dispute';
    case SitePage = 'site_page';
    case SiteMessage = 'site_message';

    public function label(): string
    {
        return match ($this) {
            self::User => 'مستخدم',
            self::Role => 'دور',
            self::Device => 'جهاز',
            self::DeviceChangeRequest => 'طلب تغيير جهاز',
            self::SecurityEvent => 'حدث أمني',
            self::Block => 'حظر',
            self::Delegation => 'تفويض',
            self::Setting => 'الإعدادات العامة',
            self::AppVersion => 'إصدار التطبيق',
            self::SiteSetting => 'إعدادات الموقع',
            self::ListValue => 'قيمة قائمة',
            self::Region => 'منطقة تشغيلية',
            self::Governorate => 'محافظة',
            self::Holiday => 'عطلة رسمية',
            self::KpiWeight => 'أوزان المؤشرات',
            self::ComparisonGroup => 'مجموعة مقارنة',
            self::Item => 'صنف',
            self::ItemPrice => 'سعر صنف',
            self::UnitCost => 'تكلفة الوحدة',
            self::Batch => 'دفعة',
            self::Location => 'موقع مستودع',
            self::StockReceipt => 'إدخال بضاعة',
            self::Transfer => 'صرف',
            self::SampleRequest => 'طلب عينات',
            self::WithdrawRequest => 'طلب سحب',
            self::StockCount => 'جرد',
            self::DamageReport => 'تقرير تالف',
            self::Agent => 'وكيل',
            self::Customer => 'عميل',
            self::Delivery => 'تسليم',
            self::CustomerReturn => 'مرتجع عميل',
            self::AgentReturn => 'إرجاع وكيل',
            self::VisitPoint => 'جهة زيارة',
            self::Visit => 'زيارة',
            self::DailyReport => 'تقرير يومي',
            self::ManagerVisit => 'زيارة مدير المبيعات',
            self::Leave => 'إجازة',
            self::QaFlag => 'علامة مراقبة',
            self::Investigation => 'ملف تحقيق',
            self::Task => 'مهمة',
            self::TaskSubmission => 'تسليم مهمة',
            self::Deduction => 'خصم',
            self::DepartmentRequest => 'طلب بين الأقسام',
            self::PeriodicReport => 'تقرير دوري',
            self::PlanRevision => 'تعديل خطة',
            self::ManualRating => 'تقييم يدوي',
            self::MonthClosing => 'إغلاق شهر',
            self::MonthWinner => 'موظف الشهر',
            self::ExpenseCategory => 'بند مصروف',
            self::Budget => 'ميزانية',
            self::Expense => 'مصروف فعلي',
            self::LegalDocument => 'وثيقة قانونية',
            self::Dispute => 'نزاع',
            self::SitePage => 'صفحة الموقع',
            self::SiteMessage => 'رسالة موقع',
        };
    }
}
