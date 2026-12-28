<?php

namespace App\Http\Resources;

use App\Models\RecallEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `RecallEvent`. Needs `batch`, `user` and `onBehalfOf` loaded.
 *
 * @mixin RecallEvent
 */
class RecallEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'batch' => new BatchRefResource($this->batch),
            'reason' => $this->reason,
            'by' => new UserRefResource($this->user),
            'on_behalf_of' => $this->onBehalfOf === null ? null : new UserRefResource($this->onBehalfOf),
            'at' => $this->occurred_at,
        ];
    }
}
