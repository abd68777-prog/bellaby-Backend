<?php

namespace App\Http\Resources;

use App\Models\TaskSubmission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `TaskSubmission`.
 *
 * @mixin TaskSubmission
 */
class TaskSubmissionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'note' => $this->note,
            'attachments' => AttachmentResource::collection($this->attachments),
            'submitted_at' => $this->submitted_at->toIso8601ZuluString(),
            'decision' => $this->decision,
            'reject_reason' => $this->reject_reason,
            'decided_by' => $this->decider === null ? null : new UserRefResource($this->decider),
            'decided_at' => $this->decided_at?->toIso8601ZuluString(),
        ];
    }
}
