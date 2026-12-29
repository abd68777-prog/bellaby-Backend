<?php

namespace App\Http\Resources;

use App\Models\AgentReturn;
use App\Models\AgentReturnLine;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `AgentReturn`. Needs `AgentReturn::RELATIONS` loaded.
 *
 * @mixin AgentReturn
 */
class AgentReturnResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $person = fn (?User $user): ?UserRefResource => $user === null ? null : new UserRefResource($user);

        return [
            'id' => $this->id,
            'agent' => ['id' => $this->agent->id, 'name' => $this->agent->name, 'governorates' => UserResource::governorates($this->agent)],
            'to_location' => $this->toLocation === null ? null : new LocationRefResource($this->toLocation),
            'status' => $this->status,
            'reason' => new ListEntryResource($this->reason),
            'note' => $this->note,
            'lines' => $this->lines->map(fn (AgentReturnLine $line): array => [
                'id' => $line->id,
                'item' => new ItemRefResource($line->batch->item),
                'batch' => new BatchRefResource($line->batch),
                'quantity' => $line->quantity,
                'received_quantity' => $line->received_quantity,
            ])->all(),
            'created_by' => new UserRefResource($this->creator),
            'created_on_behalf_of_agent' => $this->created_on_behalf_of_agent,
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'decided_by' => $person($this->decider),
            'decided_at' => $this->decided_at?->toIso8601ZuluString(),
            'decision_reason' => $this->decision_reason,
            'on_behalf_of' => $person($this->onBehalfOf),
            'received_by' => $person($this->receiver),
            'received_at' => $this->received_at?->toIso8601ZuluString(),
            'reference' => $this->reference(),
        ];
    }
}
