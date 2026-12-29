<?php

namespace App\Http\Resources;

use App\Enums\TransferStatus;
use App\Models\RejectedReceipt;
use App\Models\SampleRequest;
use App\Models\Transfer;
use App\Models\TransferLine;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `Transfer`. Needs `Transfer::RELATIONS` loaded.
 *
 * @mixin Transfer
 */
class TransferResource extends JsonResource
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
            'from_location' => new LocationRefResource($this->fromLocation),
            'to_location' => new LocationRefResource($this->toLocation),
            'status' => $this->status,
            'lines' => $this->lines->map(fn (TransferLine $line): array => [
                'id' => $line->id,
                'item' => new ItemRefResource($line->batch->item),
                'batch' => new BatchRefResource($line->batch),
                'quantity' => $line->quantity,
            ])->all(),
            'total_quantity' => (int) $this->lines->sum('quantity'),
            'sample_request_id' => $this->sample_request_id,
            'note' => $this->note,
            'created_by' => new UserRefResource($this->creator),
            'created_at' => $this->created_at,
            'received_by' => $person($this->receiver),
            'received_at' => $this->received_at,
            'cancelled_by' => $person($this->canceller),
            'cancelled_at' => $this->cancelled_at,
            'cancel_reason' => $this->cancel_reason,
            'hours_in_transit' => $this->status === TransferStatus::InTransit ? (int) $this->created_at->diffInHours(now()) : null,
            'sample_request_reference' => $this->sample_request_id === null ? null : SampleRequest::referenceOf($this->sample_request_id),
            'rejected_receipts' => $this->rejectedReceipts->map(fn (RejectedReceipt $receipt): array => [
                'by' => new UserRefResource($receipt->user),
                'attempted_at' => $receipt->attempted_at->toIso8601ZuluString(),
                'received_at' => $receipt->received_at->toIso8601ZuluString(),
            ])->all(),
        ];
    }
}
