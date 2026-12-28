<?php

namespace App\Http\Resources;

use App\Models\StockCountLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `StockCountLine`. Needs `batch.item` and `counter` loaded.
 *
 * @mixin StockCountLine
 */
class StockCountLineResource extends JsonResource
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
            'actual_qty' => $this->actual_qty,
            'expected_qty' => $this->expected_qty,
            'difference' => $this->difference(),
            'counted_at' => $this->counted_at,
            'counted_by' => new UserRefResource($this->counter),
            'superseded' => $this->superseded,
            'expected_recalculated' => $this->expected_recalculated,
        ];
    }
}
