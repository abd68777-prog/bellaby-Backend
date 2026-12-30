<?php

namespace App\Enums;

use LogicException;

/**
 * Every `code` in the API contract. Clients build their logic on these values.
 */
enum ErrorCode: string
{
    case Unauthenticated = 'unauthenticated';
    case Forbidden = 'forbidden';
    case NotFound = 'not_found';
    case ValidationFailed = 'validation_failed';
    case TooManyRequests = 'too_many_requests';
    case PhoneNotRegistered = 'phone_not_registered';
    case OtpInvalid = 'otp_invalid';
    case OtpExpired = 'otp_expired';
    case OtpAttemptsExceeded = 'otp_attempts_exceeded';
    case DeviceNotAuthorized = 'device_not_authorized';
    case DeviceChangePending = 'device_change_pending';
    case DeviceBlocked = 'device_blocked';
    case AccountDisabled = 'account_disabled';
    case AccountNotProvisioned = 'account_not_provisioned';
    case EmailBlocked = 'email_blocked';
    case AppUpdateRequired = 'app_update_required';
    case AlreadyDecided = 'already_decided';
    case InvalidStatus = 'invalid_status';
    case SelfDecisionForbidden = 'self_decision_forbidden';
    case ItemTypeNotAllowedHere = 'item_type_not_allowed_here';
    case BatchSuspended = 'batch_suspended';
    case BatchExpiryMismatch = 'batch_expiry_mismatch';
    case BatchExpired = 'batch_expired';
    case NearExpiryConfirmationRequired = 'near_expiry_confirmation_required';
    case InsufficientStock = 'insufficient_stock';
    case PaymentTermExceeded = 'payment_term_exceeded';
    case ReturnExceedsDelivered = 'return_exceeds_delivered';
    case LinesLocked = 'lines_locked';
    case PriceInPast = 'price_in_past';
    case WrongItemType = 'wrong_item_type';
    case LeaveBeforeCurrentMonth = 'leave_before_current_month';
    case LeaveAlreadyDecided = 'leave_already_decided';
    case DeclarationRequired = 'declaration_required';
    case PlanResponsibleOutsideDepartment = 'plan_responsible_outside_department';
    case AssigneeNotAllowed = 'assignee_not_allowed';
    case WeightsMustTotal100 = 'weights_must_total_100';
    case MonthClosed = 'month_closed';
    case MonthNotClosed = 'month_not_closed';
    case SystemEntryLocked = 'system_entry_locked';
    case SystemRoleLocked = 'system_role_locked';
    case RoleInUse = 'role_in_use';
    case RepActive = 'rep_active';
    case DelegationOverlap = 'delegation_overlap';
    case BatchTooLarge = 'batch_too_large';
    case FileTooLarge = 'file_too_large';
    case FileTypeNotAllowed = 'file_type_not_allowed';
    case IdempotencyKeyReused = 'idempotency_key_reused';
    case MinAboveLatest = 'min_above_latest';
    case AlreadyReversed = 'already_reversed';
    case ExceedsRequested = 'exceeds_requested';
    case ItemNotRequested = 'item_not_requested';
    case CountInProgress = 'count_in_progress';
    case CountHasNoLines = 'count_has_no_lines';
    case BatchAlreadySuspended = 'batch_already_suspended';
    case BatchNotSuspended = 'batch_not_suspended';
    case RatingLocked = 'rating_locked';
    case VisitPointDisabled = 'visit_point_disabled';
    case BothPointsLinked = 'both_points_linked';
    case AlreadyReferred = 'already_referred';
    case CustomerDuplicateName = 'customer_duplicate_name';
    case HolidayInPast = 'holiday_in_past';
    case HolidayDuplicate = 'holiday_duplicate';
    case ItemInactive = 'item_inactive';
    case PriceAlreadyStarted = 'price_already_started';
    case RolePlatformMismatch = 'role_platform_mismatch';
    case EmailTaken = 'email_taken';
    case PhoneTaken = 'phone_taken';
    case AlreadyHandled = 'already_handled';
    case AlreadyLifted = 'already_lifted';
    case BlockDuplicate = 'block_duplicate';
    case AlreadyExpired = 'already_expired';
    case SubmissionEmpty = 'submission_empty';
    case RevisionPending = 'revision_pending';
    case LinkedTasksOpen = 'linked_tasks_open';
    case LeaveOverlap = 'leave_overlap';
    case MonthInFuture = 'month_in_future';
    case TransferCancelled = 'transfer_cancelled';
    case TransferAlreadyReceived = 'transfer_already_received';
    case WithdrawCancelled = 'withdraw_cancelled';
    case WithdrawQuantityExceeds = 'withdraw_quantity_exceeds';
    case ReportSessionNotFound = 'report_session_not_found';

    /**
     * Text ready to be shown to the user.
     */
    public function message(): string
    {
        return __('errors.'.$this->value);
    }

    /**
     * `holiday_in_past` is 422 when adding and 409 when deleting: pass the
     * latter to ApiException explicitly.
     */
    public function status(): int
    {
        return match ($this) {
            self::Unauthenticated,
            self::OtpInvalid,
            self::OtpExpired => 401,
            self::Forbidden,
            self::DeviceNotAuthorized,
            self::DeviceBlocked,
            self::AccountDisabled,
            self::AccountNotProvisioned,
            self::EmailBlocked,
            self::SelfDecisionForbidden => 403,
            self::NotFound,
            self::PhoneNotRegistered => 404,
            self::DeviceChangePending,
            self::AlreadyDecided,
            self::InvalidStatus,
            self::LinesLocked,
            self::LeaveAlreadyDecided,
            self::MonthClosed,
            self::MonthNotClosed,
            self::SystemEntryLocked,
            self::SystemRoleLocked,
            self::RoleInUse,
            self::RepActive,
            self::DelegationOverlap,
            self::AlreadyReversed,
            self::CountInProgress,
            self::BatchAlreadySuspended,
            self::BatchNotSuspended,
            self::RatingLocked,
            self::VisitPointDisabled,
            self::BothPointsLinked,
            self::AlreadyReferred,
            self::ItemInactive,
            self::PriceAlreadyStarted,
            self::AlreadyHandled,
            self::AlreadyLifted,
            self::AlreadyExpired,
            self::RevisionPending,
            self::LinkedTasksOpen => 409,
            self::BatchTooLarge,
            self::FileTooLarge => 413,
            self::AppUpdateRequired => 426,
            self::TooManyRequests,
            self::OtpAttemptsExceeded => 429,
            self::HolidayInPast,
            self::ValidationFailed,
            self::ItemTypeNotAllowedHere,
            self::BatchSuspended,
            self::BatchExpiryMismatch,
            self::BatchExpired,
            self::NearExpiryConfirmationRequired,
            self::InsufficientStock,
            self::PaymentTermExceeded,
            self::ReturnExceedsDelivered,
            self::PriceInPast,
            self::WrongItemType,
            self::LeaveBeforeCurrentMonth,
            self::DeclarationRequired,
            self::PlanResponsibleOutsideDepartment,
            self::AssigneeNotAllowed,
            self::WeightsMustTotal100,
            self::FileTypeNotAllowed,
            self::IdempotencyKeyReused,
            self::MinAboveLatest,
            self::ExceedsRequested,
            self::ItemNotRequested,
            self::CountHasNoLines,
            self::CustomerDuplicateName,
            self::HolidayDuplicate,
            self::RolePlatformMismatch,
            self::EmailTaken,
            self::PhoneTaken,
            self::BlockDuplicate,
            self::SubmissionEmpty,
            self::LeaveOverlap,
            self::MonthInFuture => 422,
            self::TransferCancelled,
            self::TransferAlreadyReceived,
            self::WithdrawCancelled,
            self::WithdrawQuantityExceeds,
            self::ReportSessionNotFound => throw new LogicException("[{$this->value}] is a sync item result, not an HTTP response."),
        };
    }
}
