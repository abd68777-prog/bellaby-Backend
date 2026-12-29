<?php

namespace App\Http\Resources;

use App\Models\CustomerReturn;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `CustomerReturn`. Needs `CustomerReturn::RELATIONS` loaded.
 *
 * @mixin CustomerReturn
 */
class CustomerReturnResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $person = fn (?User $user): ?UserRefResource => $user === null ? null : new UserRefResource($user);
        $delivery = $this->line->delivery;
        $agent = $delivery->agent;

        return [
            'id' => $this->id,
            'delivery_id' => $delivery->id,
            'delivery_line' => new DeliveryLineResource($this->line),
            'customer' => ['id' => $delivery->customer->id, 'name' => $delivery->customer->name],
            'agent' => ['id' => $agent->id, 'name' => $agent->name, 'governorates' => UserResource::governorates($agent)],
            'quantity' => $this->quantity,
            'reason' => new ListEntryResource($this->reason),
            'note' => $this->note,
            'status' => $this->status,
            'responsibility' => $this->responsibility,
            'created_by' => new UserRefResource($this->creator),
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'decided_by' => $person($this->decider),
            'decided_at' => $this->decided_at?->toIso8601ZuluString(),
            'decision_reason' => $this->decision_reason,
            'on_behalf_of' => $person($this->onBehalfOf),
            'reference' => $this->reference(),
            'attachments' => AttachmentResource::collection($this->attachments),
        ];
    }
}
