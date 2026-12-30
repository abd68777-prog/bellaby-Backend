<?php

namespace App\Http\Resources;

use App\Models\Deduction;
use App\Models\Investigation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `Deduction`. Needs `Deduction::RELATIONS` loaded for a list.
 *
 * @mixin Deduction
 */
class DeductionResource extends JsonResource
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
            'user' => new UserRefResource($this->user),
            'month' => $this->month,
            'amount' => $this->amount,
            'source' => $this->source,
            'reason' => $this->reason,
            'task_id' => $this->task_id,
            // The file is confidential, even from the employee and Accounting.
            'investigation_id' => $this->investigation_id !== null && $this->user_id !== $viewer->id && self::mayKnowOfInvestigations($viewer) ? $this->investigation_id : null,
            'reverses_id' => $this->reverses_id,
            'reversed_by_id' => $this->reversal?->id,
            'created_by' => new UserRefResource($this->creator),
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'kind' => $this->kind(),
        ];
    }

    /**
     * Asked once, not for each row: a permission the viewer lacks is looked for
     * in their delegations.
     */
    private static function mayKnowOfInvestigations(User $viewer): bool
    {
        return once(fn (): bool => $viewer->checkPermissionTo(Investigation::VIEW));
    }
}
