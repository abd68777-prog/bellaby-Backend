<?php

namespace App\Http\Resources;

use App\Models\Flag;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `Flag`. Needs `subject` and `closer` loaded.
 *
 * @mixin Flag
 */
class FlagResource extends JsonResource
{
    /**
     * @param  array{title: string, owner: ?UserRefResource, occurred_at: ?string, fields: list<array{label: string, value: string}>}  $ref  A summary of the record the flag is about.
     */
    public function __construct(Flag $flag, private readonly array $ref)
    {
        parent::__construct($flag);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'status' => $this->status,
            'subject_user' => new UserRefResource($this->subject),
            'ref_type' => $this->ref_type,
            'ref_id' => $this->ref_id,
            'details' => (object) $this->details,
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'closed_by' => $this->closer === null ? null : new UserRefResource($this->closer),
            'closed_at' => $this->closed_at?->toIso8601ZuluString(),
            'note' => $this->note,
            // The last three have nothing until monitoring handles flags (BE-39).
            'investigation_id' => null,
            'handling_work_hours' => null,
            'due_at' => $this->due_at?->toIso8601ZuluString(),
            'closed_on_behalf_of' => null,
            'ref' => $this->ref,
        ];
    }
}
