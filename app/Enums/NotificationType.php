<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

enum NotificationType: string
{
    use HasOptions;

    case TransferInTransit = 'transfer_in_transit';
    case TransferCancelled = 'transfer_cancelled';
    case TransferReceiptRejected = 'transfer_receipt_rejected';
    case TransferUnconfirmed = 'transfer_unconfirmed';
    case SampleRequestNew = 'sample_request_new';
    case SampleRequestDispatched = 'sample_request_dispatched';
    case SampleRequestRejected = 'sample_request_rejected';
    case WithdrawRequested = 'withdraw_requested';
    case WithdrawCancelled = 'withdraw_cancelled';
    case StockCountAssigned = 'stock_count_assigned';
    case StockCountSubmitted = 'stock_count_submitted';
    case StockCountReturned = 'stock_count_returned';
    case BatchSuspended = 'batch_suspended';
    case BatchUnsuspended = 'batch_unsuspended';
    case ExpiryAlert = 'expiry_alert';
    case LowStock = 'low_stock';
    case DamageReported = 'damage_reported';
    case ReturnReported = 'return_reported';
    case AgentReturnRequested = 'agent_return_requested';
    case AgentReturnApproved = 'agent_return_approved';
    case AgentReturnReceived = 'agent_return_received';
    case ReturnDecided = 'return_decided';
    case PaymentDueSoon = 'payment_due_soon';
    case PaymentDueToday = 'payment_due_today';
    case PaymentOverdue = 'payment_overdue';
    case DeliveryApprovalRequested = 'delivery_approval_requested';
    case DeliveryApprovalDecided = 'delivery_approval_decided';
    case TaskAssigned = 'task_assigned';
    case TaskSubmitted = 'task_submitted';
    case TaskDecided = 'task_decided';
    case TaskOverdue = 'task_overdue';
    case DepartmentRequestNew = 'department_request_new';
    case DepartmentRequestDecided = 'department_request_decided';
    case PeriodicReportDue = 'periodic_report_due';
    case PeriodicReportSubmitted = 'periodic_report_submitted';
    case PeriodicReportReviewed = 'periodic_report_reviewed';
    case PeriodicReportDecided = 'periodic_report_decided';
    case PlanRevisionRequested = 'plan_revision_requested';
    case PlanRevisionDecided = 'plan_revision_decided';
    case LeaveRequested = 'leave_requested';
    case LeaveDecided = 'leave_decided';
    case LeaveCancelled = 'leave_cancelled';
    case DailyReportRated = 'daily_report_rated';
    case DailyReportRatingDue = 'daily_report_rating_due';
    case FlagRaised = 'flag_raised';
    case FlagDueSoon = 'flag_due_soon';
    case InvestigationAwaitingDecision = 'investigation_awaiting_decision';
    case DisputeAwaitingDecision = 'dispute_awaiting_decision';
    case DisputeReferred = 'dispute_referred';
    case LegalDocumentExpiring = 'legal_document_expiring';
    case DeviceChangeRequested = 'device_change_requested';
    case SecurityEvent = 'security_event';
    case MonthClosingWaiting = 'month_closing_waiting';
    case EmployeeOfMonthReady = 'employee_of_month_ready';
    case DeductionsFinal = 'deductions_final';
    case DeductionRecorded = 'deduction_recorded';
    case DeductionReversed = 'deduction_reversed';
    case SiteMessageNew = 'site_message_new';
    case AppUpdateAvailable = 'app_update_available';

    public function label(): string
    {
        return match ($this) {
            self::TransferInTransit => 'صرف جديد بالطريق إليك',
            self::TransferCancelled => 'أُلغي صرف كان بالطريق إليك',
            self::TransferReceiptRejected => 'رُفض تأكيد استلام لصرف ملغى',
            self::TransferUnconfirmed => 'صرف لم يُؤكَّد بعد المهلة',
            self::SampleRequestNew => 'طلب عينات جديد',
            self::SampleRequestDispatched => 'صُرف طلب العينات',
            self::SampleRequestRejected => 'رُفض طلب العينات',
            self::WithdrawRequested => 'طلب سحب منك',
            self::WithdrawCancelled => 'أُلغي طلب السحب',
            self::StockCountAssigned => 'جرد مسند إليك',
            self::StockCountSubmitted => 'جرد بانتظار الاعتماد',
            self::StockCountReturned => 'أُعيد الجرد لإعادة العدّ',
            self::BatchSuspended => 'أُوقفت دفعة لديك',
            self::BatchUnsuspended => 'فُكّ إيقاف دفعة لديك',
            self::ExpiryAlert => 'دفعات قريبة الانتهاء',
            self::LowStock => 'صنف تحت الحد الأدنى',
            self::DamageReported => 'تقرير تالف بانتظار قرارك',
            self::ReturnReported => 'مرتجع صيدلية بانتظار قرارك',
            self::AgentReturnRequested => 'طلب إرجاع وكيل بانتظار قرارك',
            self::AgentReturnApproved => 'اعتُمد إرجاعك للمستودع',
            self::AgentReturnReceived => 'استُلم الإرجاع في المستودع',
            self::ReturnDecided => 'قُرّر في مرتجعك أو تالفك',
            self::PaymentDueSoon => 'تسليم يستحق قريبًا',
            self::PaymentDueToday => 'تسليم يستحق اليوم',
            self::PaymentOverdue => 'تسليم تجاوز موعد السداد',
            self::DeliveryApprovalRequested => 'طلب إلغاء أو شطب تسليم',
            self::DeliveryApprovalDecided => 'قُرّر طلب الإلغاء أو الشطب',
            self::TaskAssigned => 'مهمة جديدة لك',
            self::TaskSubmitted => 'سُلّمت مهمة أسندتها',
            self::TaskDecided => 'قُبل تسليمك أو رُفض',
            self::TaskOverdue => 'مهمة متأخرة',
            self::DepartmentRequestNew => 'طلب جديد من قسم آخر',
            self::DepartmentRequestDecided => 'قُرّر طلب قسمك',
            self::PeriodicReportDue => 'موعد تقرير دوري',
            self::PeriodicReportSubmitted => 'تقرير دوري بانتظار المراجعة',
            self::PeriodicReportReviewed => 'تقرير دوري بانتظار قرارك',
            self::PeriodicReportDecided => 'قُرّر في تقريرك الدوري',
            self::PlanRevisionRequested => 'طلب تعديل خطة',
            self::PlanRevisionDecided => 'قُرّر طلب تعديل الخطة',
            self::LeaveRequested => 'طلب إجازة بانتظار قرارك',
            self::LeaveDecided => 'قُرّر طلب إجازتك',
            self::LeaveCancelled => 'أُلغيت إجازة معتمدة',
            self::DailyReportRated => 'قُيّم تقريرك اليومي',
            self::DailyReportRatingDue => 'تقارير يومية تقترب مهلة تقييمها',
            self::FlagRaised => 'علامة جديدة',
            self::FlagDueSoon => 'علامة تقترب مهلتها',
            self::InvestigationAwaitingDecision => 'ملف تحقيق بانتظار قرارك',
            self::DisputeAwaitingDecision => 'نزاع بانتظار قرارك',
            self::DisputeReferred => 'دين محال للقانوني',
            self::LegalDocumentExpiring => 'وثيقة قانونية قريبة الانتهاء',
            self::DeviceChangeRequested => 'طلب تغيير جهاز',
            self::SecurityEvent => 'محاولة دخول غير مصرّحة',
            self::MonthClosingWaiting => 'إغلاق الشهر ينتظر',
            self::EmployeeOfMonthReady => 'ترشيح موظف الشهر جاهز',
            self::DeductionsFinal => 'الخصومات نهائية',
            self::DeductionRecorded => 'سُجّل خصم عليك',
            self::DeductionReversed => 'عُكس خصم عليك',
            self::SiteMessageNew => 'رسالة جديدة من الموقع',
            self::AppUpdateAvailable => 'إصدار جديد للتطبيق',
        };
    }

    public function refType(): ?NotificationRefType
    {
        return match ($this) {
            self::TransferInTransit,
            self::TransferCancelled,
            self::TransferReceiptRejected,
            self::TransferUnconfirmed => NotificationRefType::Transfer,
            self::SampleRequestNew,
            self::SampleRequestDispatched,
            self::SampleRequestRejected => NotificationRefType::SampleRequest,
            self::WithdrawRequested,
            self::WithdrawCancelled => NotificationRefType::WithdrawRequest,
            self::StockCountAssigned,
            self::StockCountSubmitted,
            self::StockCountReturned => NotificationRefType::StockCount,
            self::BatchSuspended,
            self::BatchUnsuspended,
            self::ExpiryAlert => NotificationRefType::Batch,
            self::LowStock => NotificationRefType::Item,
            self::DamageReported => NotificationRefType::DamageReport,
            self::ReturnReported,
            self::ReturnDecided => NotificationRefType::CustomerReturn,
            self::AgentReturnRequested,
            self::AgentReturnApproved,
            self::AgentReturnReceived => NotificationRefType::AgentReturn,
            self::PaymentDueSoon,
            self::PaymentDueToday,
            self::PaymentOverdue,
            self::DeliveryApprovalRequested,
            self::DeliveryApprovalDecided => NotificationRefType::Delivery,
            self::TaskAssigned,
            self::TaskSubmitted,
            self::TaskDecided,
            self::TaskOverdue => NotificationRefType::Task,
            self::DepartmentRequestNew,
            self::DepartmentRequestDecided => NotificationRefType::DepartmentRequest,
            self::PeriodicReportDue,
            self::PeriodicReportSubmitted,
            self::PeriodicReportReviewed,
            self::PeriodicReportDecided => NotificationRefType::PeriodicReport,
            self::PlanRevisionRequested,
            self::PlanRevisionDecided => NotificationRefType::PlanRevision,
            self::LeaveRequested,
            self::LeaveDecided,
            self::LeaveCancelled => NotificationRefType::Leave,
            self::DailyReportRated,
            self::DailyReportRatingDue => NotificationRefType::DailyReport,
            self::FlagRaised,
            self::FlagDueSoon => NotificationRefType::Flag,
            self::InvestigationAwaitingDecision => NotificationRefType::Investigation,
            self::DisputeAwaitingDecision,
            self::DisputeReferred => NotificationRefType::Dispute,
            self::LegalDocumentExpiring => NotificationRefType::LegalDocument,
            self::DeviceChangeRequested => NotificationRefType::DeviceChangeRequest,
            self::SecurityEvent => NotificationRefType::SecurityEvent,
            self::MonthClosingWaiting,
            self::DeductionsFinal => NotificationRefType::MonthClosing,
            self::EmployeeOfMonthReady => NotificationRefType::MonthWinner,
            self::DeductionRecorded,
            self::DeductionReversed => NotificationRefType::Deduction,
            self::SiteMessageNew => NotificationRefType::SiteMessage,
            self::AppUpdateAvailable => null,
        };
    }

    /**
     * The contract's `x-targets` screens. The letter is the screen's area: R is
     * the representatives' app, A the agents' pages, and so on.
     *
     * @return non-empty-list<string>
     */
    public function screens(): array
    {
        return match ($this) {
            self::TransferInTransit,
            self::TransferCancelled => ['A03', 'R21'],
            self::TransferReceiptRejected,
            self::TransferUnconfirmed => ['W08'],
            self::SampleRequestNew => ['W10'],
            self::SampleRequestDispatched,
            self::SampleRequestRejected => ['M18'],
            self::WithdrawRequested,
            self::WithdrawCancelled => ['R23'],
            self::StockCountAssigned,
            self::StockCountReturned => ['W15'],
            self::StockCountSubmitted => ['W16'],
            self::BatchSuspended,
            self::BatchUnsuspended => ['A04', 'R20', 'W18'],
            self::ExpiryAlert => ['W17', 'A04'],
            self::LowStock => ['W02'],
            self::DamageReported,
            self::ReturnReported,
            self::AgentReturnRequested => ['M08'],
            self::AgentReturnApproved => ['A16', 'W13'],
            self::AgentReturnReceived => ['A16', 'M08'],
            self::ReturnDecided => ['A13'],
            self::PaymentDueSoon,
            self::PaymentDueToday,
            self::DeliveryApprovalDecided => ['A10'],
            self::PaymentOverdue => ['A10', 'M07'],
            self::DeliveryApprovalRequested,
            self::DisputeAwaitingDecision => ['I21'],
            self::TaskAssigned,
            self::TaskDecided,
            self::TaskOverdue => ['G07', 'R25'],
            self::TaskSubmitted => ['G07'],
            self::DepartmentRequestNew,
            self::DepartmentRequestDecided => ['G10'],
            self::PeriodicReportDue,
            self::PeriodicReportDecided => ['G12'],
            self::PeriodicReportSubmitted => ['G13'],
            self::PeriodicReportReviewed => ['G14'],
            self::PlanRevisionRequested,
            self::PlanRevisionDecided => ['G16'],
            self::LeaveRequested => ['G18'],
            self::LeaveDecided => ['G17', 'R28'],
            self::LeaveCancelled => ['G18'],
            self::DailyReportRated => ['R10'],
            self::DailyReportRatingDue => ['S02'],
            self::FlagRaised => ['S08'],
            self::FlagDueSoon => ['S09'],
            self::InvestigationAwaitingDecision => ['S15'],
            self::DisputeReferred => ['I20'],
            self::LegalDocumentExpiring => ['I17'],
            self::DeviceChangeRequested => ['I06'],
            self::SecurityEvent => ['I07'],
            self::MonthClosingWaiting => ['E06', 'I12'],
            self::EmployeeOfMonthReady => ['E09'],
            self::DeductionsFinal => ['I12'],
            self::DeductionRecorded,
            self::DeductionReversed => ['G05', 'R29'],
            self::SiteMessageNew => ['M11', 'S12'],
            self::AppUpdateAvailable => ['R02'],
        };
    }

    /**
     * The one screen that suits the recipient's role.
     */
    public function screenFor(User $user): string
    {
        $area = match (true) {
            $user->type === UserType::Rep => 'R',
            $user->hasRole(SystemRole::Agent) => 'A',
            $user->hasRole(SystemRole::Executive) => 'E',
            $user->hasRole(SystemRole::Monitoring) => 'S',
            $user->hasRole(SystemRole::Accounting) => 'I',
            default => null,
        };

        $screens = $this->screens();

        return Arr::first($screens, fn (string $screen): bool => $area !== null && Str::startsWith($screen, $area))
            ?? Arr::first($screens, fn (string $screen): bool => ! Str::startsWith($screen, ['A', 'R']))
            ?? $screens[0];
    }
}
