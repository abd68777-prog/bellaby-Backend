<?php

namespace App\Http\Resources;

use App\Models\DamageReport;
use App\Models\DamageReportLine;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `DamageReport`. Needs `DamageReport::RELATIONS` loaded.
 *
 * @mixin DamageReport
 */
class DamageReportResource extends JsonResource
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
            'location' => new LocationRefResource($this->location),
            'status' => $this->status,
            'reason' => new ListEntryResource($this->reason),
            'lines' => $this->lines->map(fn (DamageReportLine $line): array => [
                'id' => $line->id,
                'item' => new ItemRefResource($line->batch->item),
                'batch' => new BatchRefResource($line->batch),
                'quantity' => $line->quantity,
            ])->all(),
            'note' => $this->note,
            'attachments' => AttachmentResource::collection($this->attachments),
            'responsibility' => $this->responsibility,
            'created_by' => new UserRefResource($this->creator),
            'created_at' => $this->created_at,
            'decided_by' => $person($this->decider),
            'decided_at' => $this->decided_at,
            'decision_reason' => $this->decision_reason,
            'on_behalf_of' => $person($this->onBehalfOf),
        ];
    }
}
