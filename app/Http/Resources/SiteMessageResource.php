<?php

namespace App\Http\Resources;

use App\Models\SiteMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `SiteMessage`. Needs `handler` loaded.
 *
 * @mixin SiteMessage
 */
class SiteMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'type' => $this->type,
            'message' => $this->message,
            'status' => $this->status,
            'handled_by' => $this->handler === null ? null : new UserRefResource($this->handler),
            'handled_at' => $this->handled_at?->toIso8601ZuluString(),
            'handling_note' => $this->handling_note,
            'created_at' => $this->created_at->toIso8601ZuluString(),
        ];
    }
}
