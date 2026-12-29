<?php

namespace App\Http\Resources;

use App\Models\DeliveryLine;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `DeliveryLine`. Needs `batch.item` loaded.
 *
 * @mixin DeliveryLine
 */
class DeliveryLineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'item' => new ItemRefResource($this->batch->item),
            'batch' => new BatchRefResource($this->batch),
            'quantity' => $this->quantity,
            'unit_price' => Money::of($this->unit_price),
            'line_value' => Money::of($this->unit_price)->times($this->quantity),
            'returned_accepted' => $this->returned_accepted,
            'returned_pending' => $this->returned_pending,
            'returnable_quantity' => $this->returnable(),
        ];
    }
}
