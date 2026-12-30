<?php

namespace App\Enums;

/**
 * What the monthly score of a role is made of. Each role has its own, which are
 * fixed; the executive changes only what each one weighs.
 */
enum Kpi: string
{
    // Shared by several roles.
    case TasksOnTime = 'tasks_on_time';
    case ReportsOnTime = 'reports_on_time';
    case ManualRating = 'manual_rating';
    case RepeatOrders = 'repeat_orders';

    case ConfirmedVisits = 'confirmed_visits';
    case PlannedVisits = 'planned_visits';
    case Attendance = 'attendance';
    case SupervisorRating = 'supervisor_rating';

    case RepsPerformance = 'reps_performance';
    case DailyReportsReview = 'daily_reports_review';
    case GovernoratesCoverage = 'governorates_coverage';
    case RepsVisitQuality = 'reps_visit_quality';

    case VisitPlan = 'visit_plan';
    case TargetCategories = 'target_categories';
    case ProductPlan = 'product_plan';
    case AllRepsPerformance = 'all_reps_performance';

    case Sales = 'sales';
    case Collection = 'collection';
    case NewCustomers = 'new_customers';
    case OwnVisits = 'own_visits';
    case ReportQuality = 'report_quality';
    case Commitment = 'commitment';

    case SalesTarget = 'sales_target';
    case PaymentsOnTime = 'payments_on_time';
    case ActiveCustomers = 'active_customers';

    case CountAccuracy = 'count_accuracy';
    case ItemsAvailability = 'items_availability';
    case WarehouseDamage = 'warehouse_damage';
    case ExpiredInWarehouse = 'expired_in_warehouse';
    case OperationsAccuracy = 'operations_accuracy';

    case FlagHandlingSpeed = 'flag_handling_speed';
    case FlagClosingRate = 'flag_closing_rate';
    case FewerRepeatedErrors = 'fewer_repeated_errors';

    case DocumentRenewal = 'document_renewal';
    case ResponseSpeed = 'response_speed';
    case DisputeHandling = 'dispute_handling';

    case DeviceRequests = 'device_requests';
    case SecurityEvents = 'security_events';

    /**
     * None for the executive, who is not rated.
     *
     * @return list<self>
     */
    public static function of(SystemRole $role): array
    {
        return match ($role) {
            SystemRole::Executive => [],
            SystemRole::Rep => [self::ConfirmedVisits, self::PlannedVisits, self::Attendance, self::SupervisorRating, self::ReportsOnTime],
            SystemRole::Supervisor => [self::RepsPerformance, self::DailyReportsReview, self::GovernoratesCoverage, self::RepsVisitQuality, self::TasksOnTime, self::ReportsOnTime],
            SystemRole::ScientificManager => [self::VisitPlan, self::TargetCategories, self::ProductPlan, self::AllRepsPerformance, self::TasksOnTime, self::ReportsOnTime],
            SystemRole::SalesManager => [self::Sales, self::Collection, self::NewCustomers, self::RepeatOrders, self::OwnVisits, self::ReportQuality, self::Commitment],
            SystemRole::Agent => [self::SalesTarget, self::PaymentsOnTime, self::ActiveCustomers, self::RepeatOrders],
            SystemRole::Logistics => [self::CountAccuracy, self::ItemsAvailability, self::WarehouseDamage, self::ExpiredInWarehouse, self::TasksOnTime, self::ReportsOnTime],
            SystemRole::WarehouseWorker => [self::TasksOnTime, self::OperationsAccuracy],
            SystemRole::Accounting => [self::ManualRating, self::ReportsOnTime, self::TasksOnTime],
            SystemRole::Monitoring => [self::FlagHandlingSpeed, self::FlagClosingRate, self::FewerRepeatedErrors, self::ManualRating, self::ReportsOnTime],
            SystemRole::Legal => [self::DocumentRenewal, self::ResponseSpeed, self::DisputeHandling, self::ManualRating, self::ReportsOnTime],
            SystemRole::It => [self::DeviceRequests, self::SecurityEvents, self::TasksOnTime, self::ManualRating, self::ReportsOnTime],
        };
    }

    public function unit(): KpiUnit
    {
        return match ($this) {
            self::ConfirmedVisits, self::OwnVisits, self::NewCustomers => KpiUnit::Count,
            self::Sales, self::SalesTarget => KpiUnit::Money,
            self::SupervisorRating, self::ManualRating => KpiUnit::Rating,
            self::FlagHandlingSpeed => KpiUnit::Hours,
            default => KpiUnit::Percent,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::TasksOnTime => 'إنجاز المهام بوقتها',
            self::ReportsOnTime => 'التقارير بوقتها',
            self::ManualRating => 'تقييم المدير التنفيذي',
            self::RepeatOrders => 'إعادة الطلب',
            self::ConfirmedVisits => 'عدد الزيارات المؤكدة',
            self::PlannedVisits => 'نسبة تنفيذ الزيارات المخططة',
            self::Attendance => 'الالتزام بالدوام',
            self::SupervisorRating => 'تقييم السوبرفايزر اليومي',
            self::RepsPerformance => 'أداء مندوبيه',
            self::DailyReportsReview => 'مراجعة التقارير اليومية',
            self::GovernoratesCoverage => 'تغطية محافظاته',
            self::RepsVisitQuality => 'جودة زيارات مندوبيه',
            self::VisitPlan => 'تحقيق خطة الزيارات',
            self::TargetCategories => 'تحقيق الفئات المستهدفة',
            self::ProductPlan => 'تحقيق خطة المنتجات',
            self::AllRepsPerformance => 'متوسط أداء المندوبين',
            self::Sales => 'المبيعات',
            self::Collection => 'التحصيل',
            self::NewCustomers => 'العملاء الجدد',
            self::OwnVisits => 'الزيارات',
            self::ReportQuality => 'جودة التقارير',
            self::Commitment => 'الالتزام',
            self::SalesTarget => 'تحقيق هدف المبيعات',
            self::PaymentsOnTime => 'السداد بموعده',
            self::ActiveCustomers => 'العملاء النشطون',
            self::CountAccuracy => 'دقة الجرد',
            self::ItemsAvailability => 'توفر الأصناف',
            self::WarehouseDamage => 'تالف المستودع',
            self::ExpiredInWarehouse => 'المنتهي قبل الصرف',
            self::OperationsAccuracy => 'دقة العمليات',
            self::FlagHandlingSpeed => 'سرعة معالجة العلامات',
            self::FlagClosingRate => 'نسبة إغلاق الملاحظات',
            self::FewerRepeatedErrors => 'انخفاض الأخطاء المتكررة',
            self::DocumentRenewal => 'تجديد الوثائق قبل انتهائها',
            self::ResponseSpeed => 'سرعة الاستجابة',
            self::DisputeHandling => 'معالجة النزاعات',
            self::DeviceRequests => 'طلبات تغيير الأجهزة',
            self::SecurityEvents => 'المحاولات غير المصرّحة',
        };
    }
}
