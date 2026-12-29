<?php

namespace App\Http\Resources;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `AuditLog`. Needs `user` and `onBehalfOf` loaded for a list.
 *
 * @mixin AuditLog
 */
class AuditLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user' => $this->user === null ? null : new UserRefResource($this->user),
            'on_behalf_of' => $this->onBehalfOf === null ? null : new UserRefResource($this->onBehalfOf),
            'action' => $this->action,
            'entity_type' => $this->entity_type,
            'entity_id' => $this->entity_id,
            // Objects even when empty, which PHP would send as lists.
            'changes' => ['before' => (object) $this->before, 'after' => (object) $this->after],
            'ip' => $this->ip,
            'created_at' => $this->created_at->toIso8601ZuluString(),
        ];
    }
}
