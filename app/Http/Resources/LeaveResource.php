<?php

namespace App\Http\Resources;

use App\Enums\LeaveStatus;
use App\Models\Leave;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `Leave`. Needs `Leave::RELATIONS` loaded.
 *
 * @mixin Leave
 */
class LeaveResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'client_uuid' => $this->client_uuid,
            'employee' => new UserRefResource($this->employee),
            'approver' => new UserRefResource($this->approver),
            'from' => $this->from_date,
            'to' => $this->to_date,
            'reason' => $this->reason,
            'status' => $this->status,
            'decided_by' => $this->decider === null ? null : new UserRefResource($this->decider),
            'decided_at' => $this->decided_at?->toIso8601ZuluString(),
            'decision_reason' => $this->decision_reason,
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'calendar_days' => (int) CarbonImmutable::parse($this->from_date)->diffInDays(CarbonImmutable::parse($this->to_date)) + 1,
            'working_days' => app(BusinessCalendar::class)->workDaysBetween($this->from_date, $this->to_date),
            // Counted only where an approver reads it: `Leave::withAbsenceFlags()`.
            'absence_flags_to_close' => $this->status === LeaveStatus::Pending && $this->resource->hasAttribute('absence_flags_to_close')
                ? (int) $this->resource->getAttribute('absence_flags_to_close')
                : null,
        ];
    }
}
