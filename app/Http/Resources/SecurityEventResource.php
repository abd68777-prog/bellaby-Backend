<?php

namespace App\Http\Resources;

use App\Models\SecurityEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `SecurityEvent`.
 *
 * @mixin SecurityEvent
 */
class SecurityEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'email' => $this->email,
            'phone' => $this->phone,
            'device_id' => $this->device_identifier,
            'ip' => $this->ip,
            'occurred_at' => $this->occurred_at,
            'action' => $this->action,
            'note' => $this->note,
            'handled_by' => $this->handledBy === null ? null : new UserRefResource($this->handledBy),
            'handled_at' => $this->handled_at,
            // The contract sets no deadline for these.
            'due_at' => null,
            'block_id' => $this->block_id,
        ];
    }
}
