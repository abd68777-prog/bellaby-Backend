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
use App\Models\Customer;
use App\Models\Flag;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitPoint;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edits visit points, merges duplicates, and rejects their visits.
 */
final readonly class SaveVisitPoint
{
    /**
     * A customer's link and a point are locked in the other order when a
     * customer is saved, so a merge may have to run again.
     */
    private const int ATTEMPTS = 3;

    public function __construct(private UnflagVisit $unflag) {}

    /**
     * @param  array<string, mixed>  $data  Validated; only what changes.
     *
     * @throws ApiException When the point is disabled.
     */
    public function update(VisitPoint $point, array $data): VisitPoint
    {
        return DB::transaction(function () use ($point, $data): VisitPoint {
            $point = VisitPoint::query()->lockForUpdate()->findOrFail($point->id);

            if ($point->status === VisitPointStatus::Disabled) {
                throw new ApiException(ErrorCode::VisitPointDisabled);
            }

            if ((clone $point)->fill($data)->isDirty()) {
                $point->audited(AuditAction::VisitPointUpdate, fn () => $point->update($data));
            }

            return $point;
        });
    }

    /**
     * The visits and the customer's link of one point move to the other, and
     * the first is disabled. Both are points the user sees.
     *
     * @throws ApiException When each has a customer.
     * @throws ValidationException When they are not two points that can merge.
     */
    public function merge(User $user, int $keepId, int $mergeId, ?string $note): VisitPoint
    {
        return DB::transaction(function () use ($user, $keepId, $mergeId, $note): VisitPoint {
            $points = VisitPoint::query()->visibleTo($user)->whereKey([$keepId, $mergeId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $keep = $points->get($keepId) ?? $this->refuse('keep_id', __('validation.exists', ['attribute' => __('validation.attributes.keep_id')]));
            $merge = $points->get($mergeId) ?? $this->refuse('merge_id', __('validation.exists', ['attribute' => __('validation.attributes.merge_id')]));

            if ($keep->status !== VisitPointStatus::Active) {
                $this->refuse('keep_id', __('validation.point_disabled'));
            }

            if ($merge->merged_into_id !== null) {
                $this->refuse('merge_id', __('validation.point_merged'));
            }

            // Two entries of one place are in one governorate, and a customer
            // is linked within theirs.
            if ($keep->governorate_id !== $merge->governorate_id) {
                $this->refuse('merge_id', __('validation.points_apart'));
            }

            $this->moveCustomer($keep, $merge);
            Visit::query()->where('visit_point_id', $merge->id)->update(['visit_point_id' => $keep->id]);
            // Those merged into it before now lead to the one that stays.
            VisitPoint::query()->where('merged_into_id', $merge->id)->update(['merged_into_id' => $keep->id]);

            $merge->audited(AuditAction::VisitPointMerge, fn () => $merge->update([
                'status' => VisitPointStatus::Disabled,
                'disabled_reason' => VisitPointDisabledReason::Merged,
                'disabled_note' => $note,
                'merged_into_id' => $keep->id,
            ]));
            $this->closeFlags($user, $keep, $merge, $note);
            // What it shows changed, so the phones take it again.
            $keep->touch();

            return $keep;
        }, self::ATTEMPTS);
    }

    /**
     * Every visit of the points that was not rejected yet.
     *
     * @param  list<int>  $pointIds  Of points the user sees.
     * @return array<int, int> How many were rejected, by point.
     */
    public function rejectVisits(User $user, array $pointIds, string $reason): array
    {
        return DB::transaction(function () use ($user, $pointIds, $reason): array {
            $rejected = [];

            foreach (VisitPoint::query()->whereKey($pointIds)->orderBy('id')->lockForUpdate()->get() as $point) {
                // Taken first: once rejected, they are no longer counted.
                $visitIds = Visit::query()->counted()->where('visit_point_id', $point->id)->lockForUpdate()->pluck('id');
                $rejected[$point->id] = Visit::query()->whereKey($visitIds)->update([
                    'verification_status' => VisitVerification::Rejected,
                    'decided_by' => $user->id,
                    'decided_at' => now(),
                    'decision_reason' => $reason,
                ]);
                Flag::closeByDecision(Flag::query()->where('ref_type', FlagRefType::Visit)->whereIn('ref_id', $visitIds), $user, VisitVerification::Rejected, $reason);

                $point->recordAudit(AuditAction::VisitPointRejectVisits, after: ['reason' => $reason, 'rejected_count' => $rejected[$point->id]]);
            }

            return $rejected;
        });
    }

    /**
     * Brings back a point that was rejected or disabled by hand, and with it
     * the visits that waited only because of it. A merged one stays with the
     * point it went into.
     *
     * @throws ApiException
     */
    public function reactivate(VisitPoint $point, string $reason): VisitPoint
    {
        return DB::transaction(function () use ($point, $reason): VisitPoint {
            $point = VisitPoint::query()->lockForUpdate()->findOrFail($point->id);

            if ($point->status === VisitPointStatus::Active || $point->merged_into_id !== null) {
                throw new ApiException(ErrorCode::InvalidStatus, details: [
                    'current_status' => $point->status,
                    'changed_by' => null,
                    'changed_at' => null,
                ]);
            }

            // Kept in the log: the point no longer says why it was disabled.
            $before = $point->auditSnapshot();
            $point->update([
                'status' => VisitPointStatus::Active,
                'disabled_reason' => null,
                'disabled_note' => null,
                'review_state' => $point->review_state === VisitPointReviewState::Rejected ? VisitPointReviewState::Accepted : $point->review_state,
            ]);
            $point->recordAudit(AuditAction::VisitPointReactivate, $before, [...$point->auditSnapshot(), 'reason' => $reason]);

            $point->visits()
                ->where('verification_status', VisitVerification::Flagged)
                ->whereNull('decided_at')
                ->lockForUpdate()
                ->eachById(fn (Visit $visit) => $this->unflag->handle($visit->setRelation('visitPoint', $point)));

            return $point;
        });
    }

    /**
     * @throws ApiException When both points have a customer.
     */
    private function moveCustomer(VisitPoint $keep, VisitPoint $merge): void
    {
        // Locked, so that a link removed meanwhile is not brought back.
        $customers = Customer::query()->whereIn('visit_point_id', [$keep->id, $merge->id])->lockForUpdate()->get();

        if ($customers->count() > 1) {
            throw new ApiException(ErrorCode::BothPointsLinked);
        }

        $customer = $customers->firstWhere('visit_point_id', $merge->id);

        $customer?->audited(AuditAction::CustomerUpdate, fn () => $customer->update(['visit_point_id' => $keep->id]));
    }

    /**
     * The merge says the two were one place, and leaves nothing to review about
     * the one that went.
     */
    private function closeFlags(User $user, VisitPoint $keep, VisitPoint $merge, ?string $note): void
    {
        $open = fn () => Flag::query()->where(['ref_type' => FlagRefType::VisitPoint, 'status' => FlagStatus::Open]);

        $open()
            ->where('type', FlagType::DuplicatePoint)
            ->where(fn (Builder $either) => $either
                ->where('ref_id', $merge->id)
                ->orWhere(fn (Builder $twin) => $twin->where('ref_id', $keep->id)->where('details->other_point_id', $merge->id)))
            ->update(['status' => FlagStatus::Confirmed, 'closed_by' => $user->id, 'closed_at' => now(), 'note' => $note, 'due_at' => null]);

        $open()
            ->where(['type' => FlagType::NewVisitPoint, 'ref_id' => $merge->id])
            ->update(['status' => FlagStatus::AutoCleared, 'closed_at' => now(), 'due_at' => null]);
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
