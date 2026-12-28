<?php

namespace App\Http\Resources;

use App\Models\User;
use App\Models\WithdrawRequest;
use App\Models\WithdrawRequestLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `WithdrawRequest`. Needs `WithdrawRequest::RELATIONS` loaded.
 *
 * @mixin WithdrawRequest
 */
class WithdrawRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $person = fn (?User $user): ?UserRefResource => $user === null ? null : new UserRefResource($user);

        return [
            'id' => $this->id,
            'reference' => $this->reference(),
            'rep' => new UserRefResource($this->rep),
            'to_location' => new LocationRefResource($this->toLocation),
            'status' => $this->status,
            'reason' => $this->reason,
            'lines' => $this->lines->map(fn (WithdrawRequestLine $line): array => [
                'id' => $line->id,
                'item' => new ItemRefResource($line->batch->item),
                'batch' => new BatchRefResource($line->batch),
                'requested_quantity' => $line->requested_quantity,
                'actual_quantity' => $line->actual_quantity,
            ])->all(),
            'created_by' => new UserRefResource($this->creator),
            'created_at' => $this->created_at,
            'confirmed_by' => $person($this->confirmer),
            'confirmed_at' => $this->confirmed_at,
            'confirmed_on_behalf' => $this->confirmed_on_behalf,
            'cancelled_by' => $person($this->canceller),
            'cancelled_at' => $this->cancelled_at,
            'cancel_reason' => $this->cancel_reason,
            'rep_active' => ! $this->rep->isDeactivated(),
        ];
    }
}
