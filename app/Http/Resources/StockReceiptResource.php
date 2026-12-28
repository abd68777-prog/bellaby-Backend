<?php

namespace App\Http\Resources;

use App\Models\StockReceipt;
use App\Models\StockReceiptLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `StockReceipt`. Needs `StockReceipt::RELATIONS` loaded.
 *
 * @mixin StockReceipt
 */
class StockReceiptResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference(),
            'location' => new LocationRefResource($this->location),
            'received_at' => $this->received_at,
            'note' => $this->note,
            'created_by' => new UserRefResource($this->creator),
            'lines' => $this->lines->map(fn (StockReceiptLine $line): array => [
                'id' => $line->id,
                'item' => new ItemRefResource($line->batch->item),
                'batch' => new BatchRefResource($line->batch),
                'quantity' => $line->quantity,
                'batch_created' => $line->batch_created,
            ])->all(),
            'received_on' => $this->received_on,
            'lines_count' => $this->lines->count(),
            'total_quantity' => (int) $this->lines->sum('quantity'),
            'reversed_at' => $this->reversed_at,
            'reversed_by' => $this->reverser === null ? null : new UserRefResource($this->reverser),
            'reverse_reason' => $this->reverse_reason,
        ];
    }
}
