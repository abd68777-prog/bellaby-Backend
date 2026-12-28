<?php

namespace App\Http\Resources;

use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `StockMovement`.
 *
 * @mixin StockMovement
 */
class StockMovementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // Seen from the place the list is filtered by, if it is.
        $locationIds = $request->attributes->get('location_ids');
        $direction = $locationIds === null ? null : (in_array($this->to_location_id, $locationIds, true) ? 'IN' : 'OUT');

        return [
            'id' => $this->id,
            'item' => new ItemRefResource($this->batch->item),
            'batch' => new BatchRefResource($this->batch),
            'from_location' => $this->fromLocation === null ? null : new LocationRefResource($this->fromLocation),
            'to_location' => $this->toLocation === null ? null : new LocationRefResource($this->toLocation),
            'quantity' => $this->quantity,
            'kind' => $this->kind,
            'ref_type' => $this->ref_type,
            'ref_id' => $this->ref_id,
            'reverses_id' => $this->reverses_id,
            'by' => new UserRefResource($this->user),
            'occurred_at' => $this->occurred_at,
            'received_at' => $this->received_at,
            'direction' => $direction,
            'signed_quantity' => $direction === null ? null : ($direction === 'IN' ? $this->quantity : -$this->quantity),
        ];
    }
}
