<?php

namespace App\Http\Resources;

use App\Models\Block;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `Block`.
 *
 * @mixin Block
 */
class BlockResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'value' => $this->value,
            'reason' => $this->reason,
            'created_by' => new UserRefResource($this->createdBy),
            'created_at' => $this->created_at,
            'lifted_at' => $this->lifted_at,
            'lift_reason' => $this->lift_reason,
            'lifted_by' => $this->liftedBy === null ? null : new UserRefResource($this->liftedBy),
        ];
    }
}
