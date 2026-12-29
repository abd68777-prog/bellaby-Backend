<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\ErrorCode;
use App\Enums\FlagRefType;
use App\Enums\FlagStatus;
use App\Enums\FlagType;
use App\Enums\VisitPointDisabledReason;
use App\Enums\VisitPointReviewState;
use App\Enums\VisitPointStatus;
use App\Enums\VisitVerification;
use App\Exceptions\ApiException;
use App\Http\Resources\UserRefResource;
use App\Models\Flag;
use App\Models\Investigation;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitPoint;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Monitoring's word on an open flag, and what follows from it.
 */
final readonly class DecideFlag
{
    /**
     * @param  Flag  $flag  As the user found it.
     * @param  FlagStatus  $decision  Cleared, Confirmed or Escalated.
     * @param  ?string  $investigationTitle  Of the file that escalating opens.
     *
     * @throws ApiException When it is no longer open.
     * @throws ValidationException When a flag of its kind is not decided so.
     */
    public function handle(User $user, Flag $flag, FlagStatus $decision, ?string $note, ?string $investigationTitle): Flag
    {
        if ($flag->status !== FlagStatus::Open) {
            $this->refuseAsClosed($flag);
        }

        $this->ensureAllowed($flag, $decision);

        return DB::transaction(function () use ($user, $flag, $decision, $note, $investigationTitle): Flag {
            // The record before its flags, like every other writer of the two.
            $point = match ($flag->ref_type) {
                FlagRefType::VisitPoint => VisitPoint::query()->lockForUpdate()->findOrFail($flag->ref_id),
                default => null,
            };

            if ($flag->ref_type === FlagRefType::Visit) {
                Visit::query()->lockForUpdate()->findOrFail($flag->ref_id);
            }

            $flag = Flag::query()->lockForUpdate()->findOrFail($flag->id);

            if ($flag->status !== FlagStatus::Open) {
                $this->refuseAsOutrun($flag);
            }

            $flag->audited(AuditAction::QaFlagDecide, fn () => $flag->update([
                'status' => $decision,
                'closed_by' => $user->id,
                'closed_at' => now(),
                'note' => $note,
                'due_at' => null,
            ]));

            if ($decision === FlagStatus::Escalated) {
                $this->openInvestigation($user, $flag, (string) $investigationTitle);
            }

            if ($point !== null && $flag->type === FlagType::NewVisitPoint) {
                $this->review($point, $decision, $note);
            }

            return $flag;
        });
    }

    /**
     * @throws ValidationException
     */
    private function ensureAllowed(Flag $flag, FlagStatus $decision): void
    {
        $refusal = match (true) {
            // The visit is decided on as a whole, which closes its flags.
            $flag->ref_type === FlagRefType::Visit && $decision !== FlagStatus::Escalated => 'validation.flag_of_visit',
            // Escalated, the point would wait for a review with no way to give it.
            $flag->type === FlagType::NewVisitPoint && $decision === FlagStatus::Escalated => 'validation.flag_of_new_point',
            $flag->type === FlagType::DuplicatePoint && $decision === FlagStatus::Confirmed => 'validation.flag_of_twin',
            default => null,
        };

        if ($refusal !== null) {
            throw ValidationException::withMessages(['decision' => __($refusal)]);
        }
    }

    private function openInvestigation(User $user, Flag $flag, string $title): void
    {
        $investigation = Investigation::query()->create([
            'subject_user_id' => $flag->subject_user_id,
            'opened_from_flag_id' => $flag->id,
            'title' => $title,
            'opened_by' => $user->id,
        ]);
        $investigation->recordAudit(AuditAction::InvestigationCreate, after: $investigation->auditSnapshot());
    }

    /**
     * Accepts the new point, or refuses it: it is disabled, its visits wait for
     * a decision, and whatever else was noticed about it no longer matters.
     */
    private function review(VisitPoint $point, FlagStatus $decision, ?string $note): void
    {
        if ($decision === FlagStatus::Cleared) {
            $point->audited(AuditAction::VisitPointUpdate, fn () => $point->update(['review_state' => VisitPointReviewState::Accepted]));

            return;
        }

        $point->audited(AuditAction::VisitPointUpdate, fn () => $point->update([
            'review_state' => VisitPointReviewState::Rejected,
            'status' => VisitPointStatus::Disabled,
            'disabled_reason' => VisitPointDisabledReason::Rejected,
            'disabled_note' => $note,
        ]));

        Visit::query()
            ->where(['visit_point_id' => $point->id, 'verification_status' => VisitVerification::Ok])
            ->whereNull('decided_at')
            ->update(['verification_status' => VisitVerification::Flagged]);

        Flag::autoClear(Flag::query()->about(FlagRefType::VisitPoint, $point->id));
    }

    /**
     * Someone else decided while this request was on its way.
     */
    private function refuseAsOutrun(Flag $flag): never
    {
        if ($flag->closer === null) {
            $this->refuseAsClosed($flag);
        }

        throw new ApiException(ErrorCode::AlreadyDecided, details: [
            'current_status' => $flag->status,
            'decided_by' => new UserRefResource($flag->closer),
            'decided_at' => $flag->closed_at?->toIso8601ZuluString(),
            'reason' => $flag->note,
            'on_behalf_of' => null,
        ]);
    }

    private function refuseAsClosed(Flag $flag): never
    {
        throw new ApiException(ErrorCode::InvalidStatus, details: [
            'current_status' => $flag->status,
            'changed_by' => $flag->closer === null ? null : new UserRefResource($flag->closer),
            'changed_at' => $flag->closed_at?->toIso8601ZuluString(),
        ]);
    }
}
