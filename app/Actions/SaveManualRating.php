<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\ErrorCode;
use App\Enums\RatingScale;
use App\Exceptions\ApiException;
use App\Models\ManualRating;
use App\Models\MonthClosing;
use App\Models\User;
use App\Support\Scoring\MonthRoster;
use Illuminate\Support\Facades\DB;

/**
 * The executive's own rating of an employee. It may be changed until the month
 * is closed.
 */
final readonly class SaveManualRating
{
    public function __construct(private MonthRoster $roster) {}

    /**
     * @param  string  $month  Y-m, one that has begun.
     *
     * @throws ApiException When the month is closed, or the employee is not rated by hand in it.
     */
    public function handle(User $rater, int $userId, string $month, RatingScale $score, ?string $note): ManualRating
    {
        return DB::transaction(function () use ($rater, $userId, $month, $score, $note): ManualRating {
            if (MonthClosing::lock($month)->closed_at !== null) {
                throw new ApiException(ErrorCode::MonthClosed);
            }

            if ($this->roster->of($month)->firstWhere('user_id', $userId)?->has_manual_item !== true) {
                throw ApiException::forField(ErrorCode::ValidationFailed, 'user_id', __('validation.not_rated_by_hand'));
            }

            $rating = ManualRating::query()->firstOrNew(['user_id' => $userId, 'month' => $month]);
            $before = $rating->exists ? $rating->auditSnapshot() : [];
            $rating->fill(['score' => $score, 'note' => $note, 'rated_by' => $rater->id, 'rated_at' => now()])->save();

            if ($before !== $rating->auditSnapshot()) {
                $rating->recordAudit(AuditAction::ManualRatingUpdate, $before, $rating->auditSnapshot());
            }

            return $rating;
        });
    }
}
