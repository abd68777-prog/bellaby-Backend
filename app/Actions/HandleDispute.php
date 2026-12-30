<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\DeliveryStatus;
use App\Enums\DisputeDecisionType;
use App\Enums\DisputeSource;
use App\Enums\DisputeStatus;
use App\Enums\ErrorCode;
use App\Enums\NotificationType;
use App\Exceptions\ApiException;
use App\Http\Resources\UserRefResource;
use App\Models\Delivery;
use App\Models\Dispute;
use App\Models\DisputeStage;
use App\Models\User;
use App\Notifications\UserNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Takes a legal file from its opening to its end. Every step locks the file
 * first, so that two requests cannot both take it. None changes the debt: it is
 * collected, cancelled or written off as any other.
 */
final readonly class HandleDispute
{
    /**
     * @param  array{title: string, description?: ?string, delivery_id?: int|string|null, customer_id?: int|string|null}  $data  Validated.
     *
     * @throws ApiException When the delivery has an open file, or is not unpaid.
     * @throws ValidationException When the customer is not the delivery's.
     */
    public function open(User $user, array $data, DisputeSource $source = DisputeSource::Direct): Dispute
    {
        return DB::transaction(function () use ($user, $data, $source): Dispute {
            $delivery = isset($data['delivery_id']) ? $this->lockDebt((int) $data['delivery_id']) : null;
            $customerId = $data['customer_id'] ?? null;

            if ($delivery !== null && $customerId !== null && (int) $customerId !== $delivery->customer_id) {
                throw ValidationException::withMessages(['customer_id' => __('validation.dispute_customer')]);
            }

            $dispute = Dispute::query()->create([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'delivery_id' => $delivery?->id,
                'customer_id' => $delivery->customer_id ?? $customerId,
                'source' => $source,
                'status' => DisputeStatus::Stage1,
                'status_changed_by' => $user->id,
                'status_changed_at' => now(),
                'opened_by' => $user->id,
                'created_at' => now(),
            ]);
            $dispute->recordAudit(AuditAction::DisputeCreate, after: $dispute->auditSnapshot());

            return $dispute;
        });
    }

    /**
     * @param  array{stage: int|string, summary: string, attachments?: ?list<string>, risk?: ?array{level: string, value?: ?string}}  $data  Validated.
     *
     * @throws ApiException When the file is at another stage.
     */
    public function completeStage(User $user, Dispute $dispute, array $data): Dispute
    {
        return DB::transaction(function () use ($user, $dispute, $data): Dispute {
            $dispute = $this->lock($dispute);
            $stage = (int) $data['stage'];

            if ($dispute->status !== DisputeStatus::atStage($stage)) {
                throw new ApiException(ErrorCode::InvalidStatus, details: [
                    'current_status' => $dispute->status,
                    'changed_by' => new UserRefResource($dispute->statusChanger),
                    'changed_at' => $dispute->status_changed_at->toIso8601ZuluString(),
                ]);
            }

            $dispute->audited(AuditAction::DisputeCompleteStage, function () use ($user, $dispute, $stage, $data): void {
                $this->record($user, $dispute, $stage, $data['summary'])->attachments()->sync($data['attachments'] ?? []);
                $this->move($user, $dispute, DisputeStatus::atStage($stage + 1), $stage === DisputeStatus::RISK_STAGE ? [
                    'risk_level' => $data['risk']['level'] ?? null,
                    'risk_value' => $data['risk']['value'] ?? null,
                ] : []);
            });

            return $dispute;
        });
    }

    /**
     * Completes the sixth stage, and sends the file up for the decision.
     *
     * @throws ApiException When a stage before it is not completed.
     */
    public function recommend(User $user, Dispute $dispute, string $recommendation): Dispute
    {
        return DB::transaction(function () use ($user, $dispute, $recommendation): Dispute {
            $dispute = $this->lock($dispute, DisputeStatus::atStage(DisputeStatus::RECOMMENDATION_STAGE));

            $dispute->audited(AuditAction::DisputeRecommend, function () use ($user, $dispute, $recommendation): void {
                $this->record($user, $dispute, DisputeStatus::RECOMMENDATION_STAGE, $recommendation);
                $this->move($user, $dispute, DisputeStatus::AwaitingDecision, ['recommendation' => $recommendation, 'recommended_at' => now()]);
            });

            // The number alone: the title may tell what the file is about.
            Notification::send(
                User::permission(Dispute::DECIDE)->whereNull('deactivated_at')->get(),
                (new UserNotification(NotificationType::DisputeAwaitingDecision, "ملف رقم {$dispute->id}", $dispute->id))->afterCommit(),
            );

            return $dispute;
        });
    }

    /**
     * @param  array{type: string, text?: ?string, reason?: ?string}  $data  Validated.
     *
     * @throws ApiException When it does not wait for a decision.
     */
    public function decide(User $user, Dispute $dispute, array $data): Dispute
    {
        return DB::transaction(function () use ($user, $dispute, $data): Dispute {
            $dispute = $this->lock($dispute, DisputeStatus::AwaitingDecision);
            $type = DisputeDecisionType::from($data['type']);

            $dispute->audited(AuditAction::DisputeDecide, fn () => $this->move($user, $dispute, DisputeStatus::atStage(DisputeStatus::EXECUTION_STAGE), [
                'decision_type' => $type,
                'decision_text' => $type === DisputeDecisionType::ApprovedRecommendation ? $dispute->recommendation : $data['text'] ?? null,
                'decision_reason' => $data['reason'] ?? null,
                'decided_by' => $user->id,
                'decided_at' => now(),
            ]));

            return $dispute;
        });
    }

    /**
     * Completes the last stage: the decision was carried out.
     *
     * @throws ApiException When nothing was decided yet, or it is closed.
     */
    public function execute(User $user, Dispute $dispute, string $summary): Dispute
    {
        return DB::transaction(function () use ($user, $dispute, $summary): Dispute {
            $dispute = $this->lock($dispute, DisputeStatus::atStage(DisputeStatus::EXECUTION_STAGE));

            $dispute->audited(AuditAction::DisputeExecute, function () use ($user, $dispute, $summary): void {
                $this->record($user, $dispute, DisputeStatus::EXECUTION_STAGE, $summary);
                $this->move($user, $dispute, DisputeStatus::Closed, ['closed_at' => now()]);
            });

            return $dispute;
        });
    }

    /**
     * What it was about is over, as when the debt was paid.
     *
     * @throws ApiException When it is up for the decision, or past it.
     */
    public function closeResolved(User $user, Dispute $dispute, string $reason): Dispute
    {
        return DB::transaction(function () use ($user, $dispute, $reason): Dispute {
            $dispute = $this->lock($dispute, ...DisputeStatus::beforeDecision());

            $dispute->audited(
                AuditAction::DisputeCloseResolved,
                fn () => $this->move($user, $dispute, DisputeStatus::ClosedResolved, ['close_reason' => $reason, 'closed_at' => now()]),
            );

            return $dispute;
        });
    }

    /**
     * The delivery is held, so that two files are not opened for it.
     *
     * @throws ApiException
     */
    private function lockDebt(int $deliveryId): Delivery
    {
        $delivery = Delivery::query()->lockForUpdate()->findOrFail($deliveryId);

        if (Dispute::query()->where('delivery_id', $delivery->id)->whereNotIn('status', DisputeStatus::closed())->exists()) {
            throw new ApiException(ErrorCode::AlreadyReferred);
        }

        // The contract's `Error` here carries no current status.
        if ($delivery->status !== DeliveryStatus::Unpaid) {
            throw new ApiException(ErrorCode::InvalidStatus);
        }

        return $delivery;
    }

    /**
     * @throws ApiException When statuses are given and it has none of them.
     */
    private function lock(Dispute $dispute, DisputeStatus ...$expected): Dispute
    {
        $dispute = Dispute::query()->lockForUpdate()->findOrFail($dispute->id);

        if ($expected !== [] && ! in_array($dispute->status, $expected, true)) {
            throw new ApiException(ErrorCode::InvalidStatus);
        }

        return $dispute;
    }

    private function record(User $user, Dispute $dispute, int $stage, string $summary): DisputeStage
    {
        return $dispute->stages()->create([
            'stage' => $stage,
            'summary' => $summary,
            'done_by' => $user->id,
            'done_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes  What changes with the status.
     */
    private function move(User $user, Dispute $dispute, DisputeStatus $status, array $attributes = []): void
    {
        $dispute->update([
            ...$attributes,
            'status' => $status,
            'status_changed_by' => $user->id,
            'status_changed_at' => now(),
        ]);
    }
}
