<?php

namespace App\Actions;

use App\Enums\FlagRefType;
use App\Enums\FlagStatus;
use App\Enums\VisitPointReviewState;
use App\Enums\VisitVerification;
use App\Models\Flag;
use App\Models\Visit;

/**
 * Returns a visit that waited for a decision to sound, once nothing is left to
 * decide: what raised its flags is gone, and its point is not a refused one.
 */
final class UnflagVisit
{
    public function handle(Visit $visit): void
    {
        if ($visit->verification_status !== VisitVerification::Flagged || $visit->decided_at !== null) {
            return;
        }

        $stands = Flag::query()
            ->about(FlagRefType::Visit, $visit->id)
            ->whereNotIn('status', [FlagStatus::Cleared, FlagStatus::AutoCleared])
            ->exists();

        if ($stands || $visit->visitPoint->review_state === VisitPointReviewState::Rejected) {
            return;
        }

        $visit->update(['verification_status' => VisitVerification::Ok]);
    }
}
