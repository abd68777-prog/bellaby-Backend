<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An employee in a picker.
 *
 * @mixin User
 */
class UserOptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'role' => UserResource::role($this->resource),
            'department' => $this->department,
            'is_active' => ! $this->isDeactivated(),
            'governorates' => UserResource::governorates($this->resource),
        ];
    }
}
