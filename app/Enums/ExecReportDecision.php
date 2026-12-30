<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ExecReportDecision: string
{
    use HasOptions;

    case Approve = 'APPROVE';
    case ApproveWithNotes = 'APPROVE_WITH_NOTES';
    case ApproveWithFollowUp = 'APPROVE_WITH_FOLLOW_UP';
    case ApproveWithAdminDecision = 'APPROVE_WITH_ADMIN_DECISION';
    case ReturnForEdit = 'RETURN_FOR_EDIT';
    case RequestInfo = 'REQUEST_INFO';

    public function label(): string
    {
        return match ($this) {
            self::Approve => 'اعتماد',
            self::ApproveWithNotes => 'اعتماد مع ملاحظات',
            self::ApproveWithFollowUp => 'اعتماد مع متابعة',
            self::ApproveWithAdminDecision => 'اعتماد مع قرار إداري',
            self::ReturnForEdit => 'إعادة للتعديل',
            self::RequestInfo => 'طلب معلومات',
        };
    }

    /**
     * Whether the report is approved. It goes back to its author otherwise.
     */
    public function approves(): bool
    {
        return $this !== self::ReturnForEdit && $this !== self::RequestInfo;
    }
}
