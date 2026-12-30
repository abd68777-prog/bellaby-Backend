<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\DeductionSource;
use App\Enums\ErrorCode;
use App\Enums\NotificationType;
use App\Exceptions\ApiException;
use App\Models\Deduction;
use App\Models\MonthClosing;
use App\Models\User;
use App\Notifications\UserNotification;
use App\Support\BusinessCalendar;
use Illuminate\Support\Facades\DB;

/**
 * Deducts from an employee, and takes a deduction back while its month is open.
 */
final readonly class SaveDeduction
{
    public function __construct(private BusinessCalendar $calendar) {}

    /**
     * @param  array{user_id: int|string, month: string, amount: string, source: DeductionSource|string, reason: string, task_id?: ?int, investigation_id?: ?int}  $data  Validated.
     *
     * @throws ApiException When the month is closed or has not begun.
     */
    public function create(User $creator, array $data): Deduction
    {
        return DB::transaction(function () use ($creator, $data): Deduction {
            if ($data['month'] > $this->calendar->currentMonth()) {
                throw ApiException::forField(ErrorCode::MonthInFuture, 'month');
            }

            $this->ensureIsOpen(MonthClosing::lock($data['month']));

            $deduction = Deduction::query()->create([...$data, 'created_by' => $creator->id]);
            $deduction->recordAudit(AuditAction::DeductionCreate, after: $deduction->auditSnapshot());
            $this->tell($deduction, NotificationType::DeductionRecorded);

            return $deduction;
        });
    }

    /**
     * @return Deduction The counter-entry.
     *
     * @throws ApiException When it was reversed before, is a counter-entry itself, or its month is closed.
     */
    public function reverse(User $creator, Deduction $deduction, string $reason): Deduction
    {
        return DB::transaction(function () use ($creator, $deduction, $reason): Deduction {
            // The month first, as everything that writes to one does.
            $month = MonthClosing::lock($deduction->month);
            $deduction = Deduction::query()->lockForUpdate()->findOrFail($deduction->id);

            if ($deduction->reverses_id !== null || $deduction->reversal()->exists()) {
                throw new ApiException(ErrorCode::AlreadyReversed);
            }

            $this->ensureIsOpen($month);

            $reversal = Deduction::query()->create([
                ...$deduction->only(['user_id', 'month', 'amount', 'source', 'task_id', 'investigation_id']),
                'reason' => $reason,
                'reverses_id' => $deduction->id,
                'created_by' => $creator->id,
            ]);
            $deduction->recordAudit(AuditAction::DeductionReverse, ['reversed_by_id' => null], ['reversed_by_id' => $reversal->id]);
            $this->tell($reversal, NotificationType::DeductionReversed);

            return $reversal;
        });
    }

    /**
     * @throws ApiException
     */
    private function ensureIsOpen(MonthClosing $month): void
    {
        if ($month->closed_at !== null) {
            throw new ApiException(ErrorCode::MonthClosed);
        }
    }

    private function tell(Deduction $deduction, NotificationType $type): void
    {
        if (! $deduction->user->isDeactivated()) {
            $deduction->user->notify((new UserNotification($type, "{$deduction->amount}$ · {$deduction->month}", $deduction->id))->afterCommit());
        }
    }
}
