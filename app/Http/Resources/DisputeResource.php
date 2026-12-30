<?php

namespace App\Http\Resources;

use App\Enums\DisputeSource;
use App\Enums\DisputeStatus;
use App\Models\Dispute;
use App\Models\DisputeStage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `Dispute`. Needs `Dispute::RELATIONS` loaded.
 *
 * @mixin Dispute
 */
class DisputeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'delivery_id' => $this->delivery_id,
            'customer' => $this->customer?->only(['id', 'name']),
            'status' => $this->status,
            'stages' => $this->stages->map(fn (DisputeStage $stage): array => [
                'stage' => $stage->stage,
                'summary' => $stage->summary,
                'done_by' => new UserRefResource($stage->doer),
                'done_at' => $stage->done_at->toIso8601ZuluString(),
                'attachments' => AttachmentResource::collection($stage->attachments),
            ])->all(),
            'risk' => $this->risk_level === null ? null : ['level' => $this->risk_level, 'value' => $this->risk_value],
            'recommendation' => $this->recommendation,
            'decision' => $this->decider === null ? null : [
                'type' => $this->decision_type,
                'text' => $this->decision_text,
                'reason' => $this->decision_reason,
                'decided_by' => new UserRefResource($this->decider),
                'decided_at' => $this->decided_at?->toIso8601ZuluString(),
            ],
            'close_reason' => $this->close_reason,
            'opened_by' => new UserRefResource($this->opener),
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'description' => $this->description,
            'source' => $this->source,
            'referred_by' => $this->source === DisputeSource::Referral ? new UserRefResource($this->opener) : null,
            'solutions' => $this->stages->firstWhere('stage', DisputeStatus::SOLUTIONS_STAGE)?->summary,
        ];
    }
}
