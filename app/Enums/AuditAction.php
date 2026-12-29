<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Illuminate\Support\Str;

/**
 * Everything the audit log records, as `<entity>.<verb>`: the `action` values of
 * GET /audit-logs/actions. Stored records keep these values, so never rename one.
 */
enum AuditAction: string
{
    use HasOptions;

    case UserCreate = 'user.create';
    case UserUpdate = 'user.update';
    case UserUpdateContract = 'user.update_contract';
    case UserDeactivate = 'user.deactivate';
    case UserActivate = 'user.activate';
    case RoleCreate = 'role.create';
    case RoleUpdate = 'role.update';
    case RoleDelete = 'role.delete';
    case DeviceBind = 'device.bind';
    case DeviceRevoke = 'device.revoke';
    case DeviceChangeRequestDecide = 'device_change_request.decide';
    case SecurityEventHandle = 'security_event.handle';
    case BlockCreate = 'block.create';
    case BlockLift = 'block.lift';
    case DelegationCreate = 'delegation.create';
    case DelegationEnd = 'delegation.end';
    case SettingUpdate = 'setting.update';
    case AppVersionUpdate = 'app_version.update';
    case SiteSettingUpdate = 'site_setting.update';
    case ListValueCreate = 'list_value.create';
    case ListValueUpdate = 'list_value.update';
    case RegionCreate = 'region.create';
    case RegionUpdate = 'region.update';
    case GovernorateCreate = 'governorate.create';
    case GovernorateUpdate = 'governorate.update';
    case HolidayCreate = 'holiday.create';
    case HolidayDelete = 'holiday.delete';
    case KpiWeightUpdate = 'kpi_weight.update';
    case ComparisonGroupUpdate = 'comparison_group.update';
    case ItemCreate = 'item.create';
    case ItemUpdate = 'item.update';
    case ItemPriceCreate = 'item_price.create';
    case ItemPriceCancel = 'item_price.cancel';
    case UnitCostCreate = 'unit_cost.create';
    case BatchSuspend = 'batch.suspend';
    case BatchUnsuspend = 'batch.unsuspend';
    case LocationCreate = 'location.create';
    case StockReceiptCreate = 'stock_receipt.create';
    case StockReceiptReverse = 'stock_receipt.reverse';
    case TransferCreate = 'transfer.create';
    case TransferReceive = 'transfer.receive';
    case TransferCancel = 'transfer.cancel';
    case SampleRequestCreate = 'sample_request.create';
    case SampleRequestReject = 'sample_request.reject';
    case SampleRequestCancel = 'sample_request.cancel';
    case WithdrawRequestCreate = 'withdraw_request.create';
    case WithdrawRequestCancel = 'withdraw_request.cancel';
    case WithdrawRequestConfirm = 'withdraw_request.confirm';
    case WithdrawRequestConfirmOnBehalf = 'withdraw_request.confirm_on_behalf';
    case StockCountCreate = 'stock_count.create';
    case StockCountSubmit = 'stock_count.submit';
    case StockCountApprove = 'stock_count.approve';
    case StockCountReturn = 'stock_count.return';
    case StockCountCancel = 'stock_count.cancel';
    case DamageReportCreate = 'damage_report.create';
    case DamageReportDecide = 'damage_report.decide';
    case AgentCreate = 'agent.create';
    case AgentUpdate = 'agent.update';
    case CustomerCreate = 'customer.create';
    case CustomerUpdate = 'customer.update';
    case DeliveryCreate = 'delivery.create';
    case DeliveryCollect = 'delivery.collect';
    case DeliveryRequestApproval = 'delivery.request_approval';
    case DeliveryDecide = 'delivery.decide';
    case DeliveryReferDispute = 'delivery.refer_dispute';
    case CustomerReturnCreate = 'customer_return.create';
    case CustomerReturnDecide = 'customer_return.decide';
    case AgentReturnCreate = 'agent_return.create';
    case AgentReturnDecide = 'agent_return.decide';
    case AgentReturnReceive = 'agent_return.receive';
    case VisitPointUpdate = 'visit_point.update';
    case VisitPointMerge = 'visit_point.merge';
    case VisitPointRejectVisits = 'visit_point.reject_visits';
    case VisitPointReactivate = 'visit_point.reactivate';
    case VisitDecide = 'visit.decide';
    case DailyReportRate = 'daily_report.rate';
    case DailyReportAddNote = 'daily_report.add_note';
    case ManagerVisitCreate = 'manager_visit.create';
    case LeaveCreate = 'leave.create';
    case LeaveCancel = 'leave.cancel';
    case LeaveDecide = 'leave.decide';
    case QaFlagDecide = 'qa_flag.decide';
    case InvestigationCreate = 'investigation.create';
    case InvestigationCompleteStage = 'investigation.complete_stage';
    case InvestigationCloseNoViolation = 'investigation.close_no_violation';
    case InvestigationSubmitForDecision = 'investigation.submit_for_decision';
    case InvestigationDecide = 'investigation.decide';
    case TaskCreate = 'task.create';
    case TaskStart = 'task.start';
    case TaskSubmit = 'task.submit';
    case TaskReassign = 'task.reassign';
    case TaskResolve = 'task.resolve';
    case TaskSubmissionDecide = 'task_submission.decide';
    case DeductionCreate = 'deduction.create';
    case DeductionReverse = 'deduction.reverse';
    case DepartmentRequestDecide = 'department_request.decide';
    case DepartmentRequestComplete = 'department_request.complete';
    case PeriodicReportCreate = 'periodic_report.create';
    case PeriodicReportUpdate = 'periodic_report.update';
    case PeriodicReportSubmit = 'periodic_report.submit';
    case PeriodicReportReview = 'periodic_report.review';
    case PeriodicReportDecide = 'periodic_report.decide';
    case PlanRevisionCreate = 'plan_revision.create';
    case PlanRevisionDecide = 'plan_revision.decide';
    case ManualRatingUpdate = 'manual_rating.update';
    case MonthClosingClose = 'month_closing.close';
    case MonthWinnerApprove = 'month_winner.approve';
    case ExpenseCategoryCreate = 'expense_category.create';
    case ExpenseCategoryUpdate = 'expense_category.update';
    case BudgetUpdate = 'budget.update';
    case ExpenseUpdate = 'expense.update';
    case LegalDocumentCreate = 'legal_document.create';
    case LegalDocumentUpdate = 'legal_document.update';
    case LegalDocumentAddVersion = 'legal_document.add_version';
    case LegalDocumentMarkIntentionalExpiry = 'legal_document.mark_intentional_expiry';
    case DisputeCreate = 'dispute.create';
    case DisputeCompleteStage = 'dispute.complete_stage';
    case DisputeRecommend = 'dispute.recommend';
    case DisputeDecide = 'dispute.decide';
    case DisputeExecute = 'dispute.execute';
    case DisputeCloseResolved = 'dispute.close_resolved';
    case SitePageUpdate = 'site_page.update';
    case SiteMessageHandle = 'site_message.handle';

    public function entity(): AuditEntity
    {
        return AuditEntity::from(Str::before($this->value, '.'));
    }

    public function label(): string
    {
        return match ($this) {
            self::UserCreate => 'إنشاء حساب',
            self::UserUpdate => 'تعديل مستخدم',
            self::UserUpdateContract => 'تعديل العقد والراتب',
            self::UserDeactivate => 'تعطيل حساب',
            self::UserActivate => 'إعادة تفعيل حساب',
            self::RoleCreate => 'إنشاء دور',
            self::RoleUpdate => 'تعديل دور',
            self::RoleDelete => 'حذف دور',
            self::DeviceBind => 'ربط جهاز',
            self::DeviceRevoke => 'فك ربط جهاز',
            self::DeviceChangeRequestDecide => 'قرار طلب تغيير الجهاز',
            self::SecurityEventHandle => 'معالجة حدث أمني',
            self::BlockCreate => 'إضافة حظر',
            self::BlockLift => 'رفع حظر',
            self::DelegationCreate => 'منح تفويض',
            self::DelegationEnd => 'إنهاء تفويض',
            self::SettingUpdate => 'تعديل الإعدادات العامة',
            self::AppVersionUpdate => 'تعديل إصدار التطبيق',
            self::SiteSettingUpdate => 'تعديل إعدادات الموقع',
            self::ListValueCreate => 'إضافة قيمة لقائمة',
            self::ListValueUpdate => 'تعديل قيمة قائمة',
            self::RegionCreate => 'إضافة منطقة تشغيلية',
            self::RegionUpdate => 'تعديل منطقة تشغيلية',
            self::GovernorateCreate => 'إضافة محافظة',
            self::GovernorateUpdate => 'تعديل محافظة',
            self::HolidayCreate => 'إضافة عطلة رسمية',
            self::HolidayDelete => 'حذف عطلة رسمية',
            self::KpiWeightUpdate => 'تعديل أوزان المؤشرات',
            self::ComparisonGroupUpdate => 'تعديل مجموعات المقارنة',
            self::ItemCreate => 'إضافة صنف',
            self::ItemUpdate => 'تعديل صنف',
            self::ItemPriceCreate => 'إضافة سعر صنف',
            self::ItemPriceCancel => 'إلغاء سعر لم يبدأ',
            self::UnitCostCreate => 'إضافة تكلفة وحدة',
            self::BatchSuspend => 'إيقاف دفعة',
            self::BatchUnsuspend => 'فك إيقاف دفعة',
            self::LocationCreate => 'إضافة موقع مستودع',
            self::StockReceiptCreate => 'إدخال بضاعة',
            self::StockReceiptReverse => 'عكس إدخال بضاعة',
            self::TransferCreate => 'اعتماد صرف',
            self::TransferReceive => 'تأكيد استلام صرف',
            self::TransferCancel => 'إلغاء صرف',
            self::SampleRequestCreate => 'طلب عينات',
            self::SampleRequestReject => 'رفض طلب عينات',
            self::SampleRequestCancel => 'إلغاء طلب عينات',
            self::WithdrawRequestCreate => 'طلب سحب',
            self::WithdrawRequestCancel => 'إلغاء طلب سحب',
            self::WithdrawRequestConfirm => 'تسليم طلب سحب',
            self::WithdrawRequestConfirmOnBehalf => 'تأكيد سحب عن مندوب معطَّل',
            self::StockCountCreate => 'إنشاء جرد',
            self::StockCountSubmit => 'إرسال جرد للاعتماد',
            self::StockCountApprove => 'اعتماد جرد',
            self::StockCountReturn => 'إرجاع جرد لإعادة العدّ',
            self::StockCountCancel => 'إلغاء جرد',
            self::DamageReportCreate => 'رفع تقرير تالف',
            self::DamageReportDecide => 'قرار تقرير تالف',
            self::AgentCreate => 'إضافة وكيل',
            self::AgentUpdate => 'تعديل وكيل',
            self::CustomerCreate => 'إضافة عميل',
            self::CustomerUpdate => 'تعديل عميل',
            self::DeliveryCreate => 'تسجيل تسليم',
            self::DeliveryCollect => 'تأكيد تحصيل',
            self::DeliveryRequestApproval => 'طلب إلغاء تسليم أو شطبه',
            self::DeliveryDecide => 'قرار إلغاء تسليم أو شطبه',
            self::DeliveryReferDispute => 'إحالة دين للقانوني',
            self::CustomerReturnCreate => 'تسجيل مرتجع عميل',
            self::CustomerReturnDecide => 'قرار مرتجع عميل',
            self::AgentReturnCreate => 'طلب إرجاع وكيل',
            self::AgentReturnDecide => 'قرار إرجاع وكيل',
            self::AgentReturnReceive => 'تأكيد استلام إرجاع وكيل',
            self::VisitPointUpdate => 'تعديل جهة زيارة',
            self::VisitPointMerge => 'دمج جهتي زيارة',
            self::VisitPointRejectVisits => 'رفض جماعي لزيارات جهة',
            self::VisitPointReactivate => 'إعادة تفعيل جهة زيارة',
            self::VisitDecide => 'قرار زيارة',
            self::DailyReportRate => 'تقييم تقرير يومي',
            self::DailyReportAddNote => 'ملاحظة على تقرير يومي',
            self::ManagerVisitCreate => 'تسجيل زيارة مدير المبيعات',
            self::LeaveCreate => 'طلب إجازة',
            self::LeaveCancel => 'إلغاء إجازة',
            self::LeaveDecide => 'قرار إجازة',
            self::QaFlagDecide => 'معالجة علامة مراقبة',
            self::InvestigationCreate => 'فتح ملف تحقيق',
            self::InvestigationCompleteStage => 'إكمال مرحلة تحقيق',
            self::InvestigationCloseNoViolation => 'إغلاق تحقيق: لا مخالفة',
            self::InvestigationSubmitForDecision => 'رفع تحقيق للقرار',
            self::InvestigationDecide => 'قرار تحقيق',
            self::TaskCreate => 'إسناد مهمة',
            self::TaskStart => 'بدء مهمة',
            self::TaskSubmit => 'تسليم مهمة',
            self::TaskReassign => 'إعادة إسناد مهمة',
            self::TaskResolve => 'قرار مهمة متأخرة',
            self::TaskSubmissionDecide => 'قرار تسليم مهمة',
            self::DeductionCreate => 'تسجيل خصم',
            self::DeductionReverse => 'عكس خصم',
            self::DepartmentRequestDecide => 'قرار طلب بين الأقسام',
            self::DepartmentRequestComplete => 'إنجاز طلب بين الأقسام',
            self::PeriodicReportCreate => 'إنشاء تقرير دوري',
            self::PeriodicReportUpdate => 'تعديل تقرير دوري',
            self::PeriodicReportSubmit => 'إرسال تقرير دوري',
            self::PeriodicReportReview => 'مراجعة تقرير دوري',
            self::PeriodicReportDecide => 'قرار تقرير دوري',
            self::PlanRevisionCreate => 'طلب تعديل خطة',
            self::PlanRevisionDecide => 'قرار تعديل خطة',
            self::ManualRatingUpdate => 'تقييم يدوي',
            self::MonthClosingClose => 'إغلاق شهر',
            self::MonthWinnerApprove => 'اعتماد موظف الشهر',
            self::ExpenseCategoryCreate => 'إضافة بند مصروف',
            self::ExpenseCategoryUpdate => 'تعديل بند مصروف',
            self::BudgetUpdate => 'تحديد ميزانية',
            self::ExpenseUpdate => 'إدخال مصروف فعلي',
            self::LegalDocumentCreate => 'إضافة وثيقة قانونية',
            self::LegalDocumentUpdate => 'تعديل وثيقة قانونية',
            self::LegalDocumentAddVersion => 'نسخة جديدة من وثيقة قانونية',
            self::LegalDocumentMarkIntentionalExpiry => 'تعليم وثيقة «منتهية بقصد»',
            self::DisputeCreate => 'فتح ملف نزاع',
            self::DisputeCompleteStage => 'إكمال مرحلة نزاع',
            self::DisputeRecommend => 'رفع توصية نزاع',
            self::DisputeDecide => 'قرار نزاع',
            self::DisputeExecute => 'تنفيذ قرار نزاع',
            self::DisputeCloseResolved => 'إغلاق نزاع: زال السبب',
            self::SitePageUpdate => 'تعديل صفحة الموقع',
            self::SiteMessageHandle => 'معالجة رسالة موقع',
        };
    }
}
