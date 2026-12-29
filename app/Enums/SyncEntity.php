<?php

namespace App\Enums;

use App\Actions\Sync\AttendanceStartSync;
use App\Actions\Sync\DailyReportNoteSync;
use App\Actions\Sync\DailyReportSync;
use App\Actions\Sync\LeaveCancellationSync;
use App\Actions\Sync\LeaveRequestSync;
use App\Actions\Sync\MarketIntelSync;
use App\Actions\Sync\SyncHandler;
use App\Actions\Sync\TransferReceiptSync;
use App\Actions\Sync\VisitPointSync;
use App\Actions\Sync\VisitSync;
use App\Actions\Sync\WithdrawHandoverSync;

/**
 * The kinds of record the app pushes, in the order the server takes them: a
 * record may rely on one of an earlier kind.
 */
enum SyncEntity: string
{
    case VisitPoint = 'visit_point';
    case AttendanceStart = 'attendance_start';
    case TransferReceipt = 'transfer_receipt';
    case Visit = 'visit';
    case WithdrawHandover = 'withdraw_handover';
    case DailyReport = 'daily_report';
    case MarketIntel = 'market_intel';
    case LeaveRequest = 'leave_request';
    case LeaveCancellation = 'leave_cancellation';
    case DailyReportNote = 'daily_report_note';

    /**
     * The key of its records in the request.
     */
    public function listName(): string
    {
        return match ($this) {
            self::MarketIntel => 'market_intel',
            default => $this->value.'s',
        };
    }

    /**
     * @return class-string<SyncHandler>
     */
    public function handler(): string
    {
        return match ($this) {
            self::VisitPoint => VisitPointSync::class,
            self::AttendanceStart => AttendanceStartSync::class,
            self::TransferReceipt => TransferReceiptSync::class,
            self::Visit => VisitSync::class,
            self::WithdrawHandover => WithdrawHandoverSync::class,
            self::DailyReport => DailyReportSync::class,
            self::MarketIntel => MarketIntelSync::class,
            self::LeaveRequest => LeaveRequestSync::class,
            self::LeaveCancellation => LeaveCancellationSync::class,
            self::DailyReportNote => DailyReportNoteSync::class,
        };
    }
}
