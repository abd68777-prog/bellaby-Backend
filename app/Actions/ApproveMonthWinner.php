<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\ErrorCode;
use App\Enums\MonthWinnerKind;
use App\Exceptions\ApiException;
use App\Http\Resources\UserRefResource;
use App\Models\MonthClosing;
use App\Models\MonthWinner;
use App\Models\User;
use App\Support\Scoring\MonthNominees;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The executive's choice of the employee or the customer of a month. It is made
 * once.
 */
final readonly class ApproveMonthWinner
{
    public function __construct(private MonthNominees $nominees) {}

    /**
     * @param  ?int  $groupId  The comparison group's id, for an employee.
     *
     * @throws ApiException When the month is not closed, one was chosen before, or the choice is not possible.
     */
    public function handle(User $user, string $month, MonthWinnerKind $kind, ?int $groupId, int $subjectId, ?string $reason): MonthWinner
    {
        return DB::transaction(function () use ($user, $month, $kind, $groupId, $subjectId, $reason): MonthWinner {
            $winner = MonthWinner::query()
                ->where(['month' => $month, 'kind' => $kind, 'comparison_group_id' => $kind === MonthWinnerKind::Employee ? $groupId : null])
                ->lockForUpdate()
                ->first();

            if (! MonthClosing::isClosed($month)) {
                throw new ApiException(ErrorCode::MonthNotClosed);
            }

            if ($winner === null) {
                $this->refuse($kind === MonthWinnerKind::Employee ? 'group_id' : 'kind', 'no_month_winner');
            }

            if ($winner->approved_at !== null) {
                throw new ApiException(ErrorCode::AlreadyDecided, details: [
                    'current_status' => 'APPROVED',
                    'decided_by' => $winner->approver === null ? null : new UserRefResource($winner->approver),
                    'decided_at' => $winner->approved_at,
                    'reason' => $winner->reason,
                    // Never by a delegate.
                    'on_behalf_of' => null,
                ]);
            }

            $nominations = $this->nominees->of(new Collection([$winner]))[$winner->id];

            if (! in_array($subjectId, array_column($nominations['candidates'], 'subject_id'), true)) {
                $this->refuse('subject_id', 'not_a_candidate');
            }

            if ($reason === null && ! in_array($subjectId, array_column($nominations['nominees'], 'subject_id'), true)) {
                $this->refuse('reason', 'month_winner_reason');
            }

            $winner->audited(AuditAction::MonthWinnerApprove, fn () => $winner->update([
                'subject_id' => $subjectId,
                'reason' => $reason,
                'approved_by' => $user->id,
                'approved_at' => now(),
            ]));

            return $winner;
        });
    }

    private function refuse(string $field, string $message): never
    {
        throw ApiException::forField(ErrorCode::ValidationFailed, $field, __("validation.{$message}"));
    }
}
