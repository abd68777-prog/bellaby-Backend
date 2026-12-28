<?php

namespace App\Http\Resources;

use App\Models\StockCount;
use App\Models\StockCountReturn;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `StockCount`. Needs `StockCount::RELATIONS` and the line
 * counts; the lines show only when loaded, which lists do not.
 *
 * @mixin StockCount
 */
class StockCountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $person = fn (?User $user): ?UserRefResource => $user === null ? null : new UserRefResource($user);

        return [
            'id' => $this->id,
            'location' => new LocationRefResource($this->location),
            'status' => $this->status,
            'assigned_to' => $person($this->assignee),
            'created_by' => new UserRefResource($this->creator),
            'created_at' => $this->created_at,
            'submitted_by' => $person($this->submitter),
            'submitted_at' => $this->submitted_at,
            'approved_by' => $person($this->approver),
            'approved_at' => $this->approved_at,
            'on_behalf_of' => $person($this->onBehalfOf),
            'return_history' => $this->returns->map(fn (StockCountReturn $return): array => [
                'reason' => $return->reason,
                'by' => new UserRefResource($return->returner),
                'at' => $return->returned_at,
            ])->all(),
            'cancel_reason' => $this->cancel_reason,
            'cancelled_by' => $person($this->canceller),
            'cancelled_at' => $this->cancelled_at,
            'lines' => StockCountLineResource::collection($this->whenLoaded('lines')),
            'note' => $this->note,
            'lines_count' => $this->lines_count,
            'differences_count' => $this->differences_count,
            'adjustments_count' => $this->adjustments_count,
            'discrepancy_ids' => $this->discrepancies->pluck('id')->all(),
        ];
    }
}
