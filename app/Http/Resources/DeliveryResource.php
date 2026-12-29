<?php

namespace App\Http\Resources;

use App\Enums\DeliveryStatus;
use App\Models\Delivery;
use App\Models\DeliveryLine;
use App\Models\User;
use App\Support\BusinessCalendar;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `Delivery`. Needs `Delivery::RELATIONS` loaded.
 *
 * @mixin Delivery
 */
class DeliveryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $daysOverdue = $this->daysOverdue();
        $dispute = $this->latestDispute;
        $viewer = $request->user();
        $person = fn (?User $user): ?UserRefResource => $user === null ? null : new UserRefResource($user);

        return [
            'id' => $this->id,
            'reference' => $this->reference(),
            'agent' => ['id' => $this->agent->id, 'name' => $this->agent->name, 'governorates' => UserResource::governorates($this->agent)],
            'customer' => ['id' => $this->customer->id, 'name' => $this->customer->name],
            'delivered_at' => $this->delivered_at->toIso8601ZuluString(),
            'expected_payment_date' => $this->expected_payment_date,
            'status' => $this->status,
            'lines' => $this->lines->map(fn (DeliveryLine $line): array => [
                'id' => $line->id,
                'item' => new ItemRefResource($line->batch->item),
                'batch' => new BatchRefResource($line->batch),
                'quantity' => $line->quantity,
                'unit_price' => Money::of($line->unit_price),
                'line_value' => Money::of($line->unit_price)->times($line->quantity),
                // Customer returns come with BE-31.
                'returned_accepted' => 0,
                'returned_pending' => 0,
                'returnable_quantity' => $line->quantity,
            ])->all(),
            'estimated_value' => Money::of($this->estimated_value),
            'collected_at' => $this->collected_at?->toIso8601ZuluString(),
            'paid_on_time' => $this->collected_at === null ? null : app(BusinessCalendar::class)->dateOf($this->collected_at) <= $this->expected_payment_date,
            'is_payment_overdue' => $daysOverdue > 0,
            'pending_request' => $this->status !== DeliveryStatus::ApprovalPending ? null : [
                'type' => $this->request_type,
                'reason' => $this->request_reason,
                'requested_at' => $this->requested_at?->toIso8601ZuluString(),
            ],
            'decision' => $this->decision === null ? null : [
                'type' => $this->request_type,
                'outcome' => $this->decision,
                'reason' => $this->decision_reason,
                'decided_by' => $person($this->decider),
                'decided_at' => $this->decided_at?->toIso8601ZuluString(),
                'on_behalf_of' => $person($this->onBehalfOf),
            ],
            'dispute_id' => $dispute?->id,
            'created_by' => new UserRefResource($this->creator),
            'days_overdue' => $daysOverdue,
            'is_stalled' => $daysOverdue >= Delivery::STALLED_AFTER_DAYS && ! $this->hasOpenDispute(),
            // The legal file is confidential: an agent learns its number only.
            'dispute' => $dispute === null || ! $viewer instanceof User || $viewer->agent_id !== null ? null : [
                'id' => $dispute->id,
                'referred_at' => $dispute->created_at->toIso8601ZuluString(),
                'status' => $dispute->status,
            ],
        ];
    }
}
