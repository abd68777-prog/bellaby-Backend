<?php

namespace App\Http\Resources;

use App\Models\DeviceChangeRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `DeviceChangeRequest`, as IT sees it.
 *
 * @mixin DeviceChangeRequest
 */
class DeviceChangeRequestResource extends JsonResource
{
    private const int STALE_HOURS = 24;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $oldDevice = $this->replacedDevice();

        return [
            'id' => $this->id,
            'user' => new UserRefResource($this->user),
            'new_device_id' => $this->device_identifier,
            'new_device_name' => $this->device_name,
            'old_device' => $oldDevice === null ? null : new DeviceResource($oldDevice),
            'old_device_last_sync_at' => $oldDevice?->last_sync_at,
            'status' => $this->status,
            'requested_at' => $this->created_at,
            'decided_by' => $this->decidedBy === null ? null : new UserRefResource($this->decidedBy),
            'decided_at' => $this->decided_at,
            'reason' => $this->reason,
            'due_at' => $this->dueAt(),
            // A decided request keeps what the decision was based on.
            'old_device_stale' => $oldDevice?->isStaleSince(($this->decided_at ?? now()->toImmutable())->subHours(self::STALE_HOURS)) ?? false,
        ];
    }
}
