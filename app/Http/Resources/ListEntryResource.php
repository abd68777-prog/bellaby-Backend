<?php

namespace App\Http\Resources;

use App\Models\ListEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `ListEntry`.
 *
 * @mixin ListEntry
 */
class ListEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'order' => $this->position,
            'is_active' => $this->is_active,
            'is_system' => $this->isSystem(),
            'system_key' => $this->system_key,
        ];
    }
}
