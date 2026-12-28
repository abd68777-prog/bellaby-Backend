<?php

namespace App\Http\Resources;

use App\Models\StockDiscrepancy;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `StockDiscrepancy`.
 *
 * @mixin StockDiscrepancy
 */
class StockDiscrepancyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'location' => new LocationRefResource($this->location),
            'item' => new ItemRefResource($this->item),
            'batch' => $this->batch === null ? null : new BatchRefResource($this->batch),
            'expected' => $this->expected,
            'actual' => $this->actual,
            'source' => $this->source,
            'ref_type' => $this->ref_type,
            'ref_id' => $this->ref_id,
            'flag_id' => $this->flag_id,
            'created_at' => $this->created_at,
        ];
    }
}
