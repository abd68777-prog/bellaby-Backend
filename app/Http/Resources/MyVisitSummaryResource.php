<?php

namespace App\Http\Resources;

use App\Models\ListEntry;
use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `MyVisitSummary`. Needs `purpose`, `outcome` and
 * `notMetReason` loaded.
 *
 * @mixin Visit
 */
class MyVisitSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $entry = fn (?ListEntry $entry): ?ListEntryResource => $entry === null ? null : new ListEntryResource($entry);

        return [
            'id' => $this->id,
            'client_uuid' => $this->client_uuid,
            'visit_point_id' => $this->visit_point_id,
            'started_at' => $this->started_at->toIso8601ZuluString(),
            'duration_minutes' => $this->ended_at === null ? null : (int) $this->started_at->diffInMinutes($this->ended_at),
            'met' => $this->met,
            'purpose' => $entry($this->purpose),
            'outcome' => $entry($this->outcome),
            'not_met_reason' => $entry($this->notMetReason),
            'follow_up_date' => $this->follow_up_date,
            'verification_status' => $this->verification_status,
        ];
    }
}
