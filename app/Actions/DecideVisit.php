<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\ErrorCode;
use App\Enums\FlagRefType;
use App\Enums\VisitVerification;
use App\Exceptions\ApiException;
use App\Http\Resources\UserRefResource;
use App\Models\Flag;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;

/**
 * Monitoring's word on a visit that waits for it. A short stock it caused is
 * settled on its own.
 */
final readonly class DecideVisit
{
    /**
     * @throws ApiException When the visit was decided, or waits for no decision.
     */
    public function handle(User $user, Visit $visit, VisitVerification $decision, ?string $reason): Visit
    {
        return DB::transaction(function () use ($user, $visit, $decision, $reason): Visit {
            $visit = Visit::query()->lockForUpdate()->findOrFail($visit->id);

            if ($visit->decided_at !== null) {
                throw new ApiException(ErrorCode::AlreadyDecided, details: [
                    'current_status' => $visit->verification_status,
                    'decided_by' => $visit->decider === null ? null : new UserRefResource($visit->decider),
                    'decided_at' => $visit->decided_at->toIso8601ZuluString(),
                    'reason' => $visit->decision_reason,
                    'on_behalf_of' => null,
                ]);
            }

            if ($visit->verification_status !== VisitVerification::Flagged) {
                throw new ApiException(ErrorCode::InvalidStatus, details: [
                    'current_status' => $visit->verification_status,
                    'changed_by' => null,
                    'changed_at' => null,
                ]);
            }

            $visit->audited(AuditAction::VisitDecide, fn () => $visit->update([
                'verification_status' => $decision,
                'decided_by' => $user->id,
                'decided_at' => now(),
                'decision_reason' => $reason,
            ]));

            Flag::closeByDecision(Flag::query()->about(FlagRefType::Visit, $visit->id), $user, $decision, $reason);

            return $visit;
        });
    }
}
