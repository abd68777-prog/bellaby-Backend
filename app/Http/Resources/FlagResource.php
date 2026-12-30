<?php

namespace App\Http\Resources;

use App\Models\Flag;
use App\Models\Investigation;
use App\Models\User;
use App\Support\FlagRefs;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `Flag`. Needs `Flag::RELATIONS` loaded.
 *
 * @mixin Flag
 *
 * @phpstan-import-type FlagRef from FlagRefs
 */
class FlagResource extends JsonResource
{
    /**
     * @param  FlagRef  $ref  A summary of the record the flag is about.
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
            'investigation_id' => $this->seesInvestigation($request->user()) ? $this->investigation?->id : null,
            'handling_work_hours' => $this->resource->handlingWorkHours(),
            'due_at' => $this->due_at?->toIso8601ZuluString(),
            // Handling flags is not delegated.
            'closed_on_behalf_of' => null,
            'ref' => $this->ref,
        ];
    }

    /**
     * That there is a file is told only to those who may know of the files, and
     * not to the one it is about.
     */
    private function seesInvestigation(User $viewer): bool
    {
        return $this->subject_user_id !== $viewer->id && self::seesInvestigations($viewer);
    }

    /**
     * Asked once for the whole list, as a check may look for a delegation.
     */
    private static function seesInvestigations(User $viewer): bool
    {
        return once(fn (): bool => $viewer->can(Investigation::VIEW));
    }
}
