<?php

namespace App\Http\Resources;

use App\Models\Device;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `Device`.
 *
 * @mixin Device
 */
class DeviceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user' => new UserRefResource($this->user),
            'device_id' => $this->identifier,
            'device_name' => $this->name,
            'status' => $this->status(),
            'bound_at' => $this->bound_at,
            'approved_by' => $this->approvedBy === null ? null : new UserRefResource($this->approvedBy),
            'last_sync_at' => $this->last_sync_at,
            'app_version' => $this->app_version,
            'revoked_at' => $this->revoked_at,
            'revoke_reason' => $this->revoke_reason,
        ];
    }
}
