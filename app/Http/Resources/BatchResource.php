<?php

namespace App\Http\Resources;

use App\Models\Batch;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * The contract's `Batch`. Needs `item` and `suspender` loaded, and `withTotals()`.
 *
 * @mixin Batch
 */
class BatchResource extends BatchRefResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $today = CarbonImmutable::parse(app(BusinessCalendar::class)->today());

        return [
            ...parent::toArray($request),
            'item' => new ItemRefResource($this->item),
            'received_total' => (int) $this->getAttribute('received_total'),
            'warehouse_on_hand' => (int) $this->getAttribute('warehouse_on_hand'),
            'days_to_expiry' => (int) $today->diffInDays(CarbonImmutable::parse($this->expiry_date)),
            'suspended_reason' => $this->suspended_reason,
            'on_hand_total' => (int) $this->getAttribute('on_hand_total'),
            'in_transit_total' => (int) $this->getAttribute('in_transit_total'),
            'suspended_at' => $this->suspended_at,
            'suspended_by' => $this->suspender === null ? null : new UserRefResource($this->suspender),
        ];
    }
}
