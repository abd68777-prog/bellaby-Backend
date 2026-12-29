<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\ErrorCode;
use App\Enums\NotificationType;
use App\Enums\RatingScale;
use App\Exceptions\ApiException;
use App\Http\Resources\DailyReportResource;
use App\Models\DailyReport;
use App\Models\User;
use App\Notifications\UserNotification;
use Illuminate\Support\Facades\DB;

/**
 * The supervisor's rating of a daily report. It is given once.
 */
final readonly class RateDailyReport
{
    /**
     * @throws ApiException When the report was rated before.
     */
    public function handle(User $user, DailyReport $report, RatingScale $score, ?string $comment): DailyReport
    {
        return DB::transaction(function () use ($user, $report, $score, $comment): DailyReport {
            $report = DailyReport::query()->lockForUpdate()->findOrFail($report->id);

            if ($report->rated_at !== null) {
                throw new ApiException(ErrorCode::RatingLocked, details: ['rating' => DailyReportResource::rating($report)]);
            }

            $report->audited(AuditAction::DailyReportRate, fn () => $report->update([
                'rating_score' => $score,
                'rating_comment' => $comment,
                'rated_by' => $user->id,
                'rated_at' => now(),
                'rated_within_work_hours' => now()->lessThanOrEqualTo($report->ratingDeadline()),
            ]));

            $rep = $report->session->rep;

            if (! $rep->isDeactivated()) {
                $rep->notify((new UserNotification(NotificationType::DailyReportRated, $report->session->work_date, $report->id))->afterCommit());
            }

            return $report;
        });
    }
}
