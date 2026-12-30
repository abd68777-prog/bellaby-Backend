<?php

namespace App\Http\Resources;

use App\Models\Deduction;
use App\Models\Investigation;
use App\Models\InvestigationStage;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `Investigation`. Needs `Investigation::RELATIONS` loaded and
 * `accessLogs` counted as `access_count`.
 *
 * @mixin Investigation
 */
class InvestigationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $viewer */
        $viewer = $request->user();

        return [
            'id' => $this->id,
            'subject_user' => new UserRefResource($this->subject),
            'opened_from_flag_id' => $this->opened_from_flag_id,
            'title' => $this->title,
            'status' => $this->status,
            'stages' => $this->stages->map(fn (InvestigationStage $stage): array => [
                'stage' => $stage->stage,
                'summary' => $stage->summary,
                'done_by' => new UserRefResource($stage->doer),
                'done_at' => $stage->done_at->toIso8601ZuluString(),
                'attachments' => AttachmentResource::collection($stage->attachments),
                'fields' => (object) $stage->fields,
            ])->all(),
            'classification' => $this->classification,
            'proposed_action' => $this->proposed_action,
            'close_reason' => $this->close_reason,
            'decision' => $this->decision($viewer),
            'created_by' => new UserRefResource($this->opener),
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'description' => $this->description,
            'access_count' => $this->access_count,
        ];
    }

    /**
     * That something was deducted is told to all who see the file, and how much
     * only to those who may see deductions.
     *
     * @return ?array<string, mixed>
     */
    private function decision(User $viewer): ?array
    {
        if ($this->decider === null) {
            return null;
        }

        $deduction = $this->deduction;

        return [
            'text' => $this->decision_text,
            'deduction_id' => $deduction?->id,
            'decided_by' => new UserRefResource($this->decider),
            'decided_at' => $this->decided_at?->toIso8601ZuluString(),
            'deduction' => $deduction !== null && self::seesDeductions($viewer)
                ? $deduction->only(['id', 'amount', 'reason', 'month'])
                : null,
        ];
    }

    /**
     * Asked once for the whole list, as a check may look for a delegation.
     */
    private static function seesDeductions(User $viewer): bool
    {
        return once(fn (): bool => $viewer->checkPermissionTo(Deduction::VIEW));
    }
}
