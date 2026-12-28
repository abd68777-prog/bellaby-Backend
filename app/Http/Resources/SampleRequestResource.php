<?php

namespace App\Http\Resources;

use App\Models\SampleRequest;
use App\Models\SampleRequestLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `SampleRequest`. Needs `SampleRequest::RELATIONS` loaded.
 *
 * @mixin SampleRequest
 */
class SampleRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference(),
            'rep' => new UserRefResource($this->rep),
            'requested_by' => new UserRefResource($this->requester),
            'status' => $this->status,
            'reason' => $this->reason,
            'lines' => $this->lines->map(fn (SampleRequestLine $line): array => [
                'id' => $line->id,
                'item' => new ItemRefResource($line->item),
                'requested_quantity' => $line->requested_quantity,
                'dispatched_quantity' => $line->dispatched_quantity,
            ])->all(),
            'transfer_id' => $this->transfer?->id,
            'transfer_reference' => $this->transfer?->reference(),
            'reject_reason' => $this->reject_reason,
            'cancel_reason' => $this->cancel_reason,
            'decided_by' => $this->decider === null ? null : new UserRefResource($this->decider),
            'decided_at' => $this->decided_at,
            'created_at' => $this->created_at,
        ];
    }
}
