<?php

namespace App\Http\Resources;

use App\Models\Governorate;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `Me`: the signed-in user.
 *
 * @mixin User
 */
class MeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing(['roles', 'governorates', 'manager', 'agent']);
        $role = $this->roles->first();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $role === null ? null : ['id' => $role->id, 'key' => $role->name, 'name' => $role->label],
            'department' => $this->department,
            'is_department_head' => $this->is_department_head,
            'manager' => $this->manager?->only(['id', 'name']),
            'agent' => $this->agent?->only(['id', 'name']),
            'governorates' => $this->governorates->map(fn (Governorate $governorate): array => $governorate->only(['id', 'name']))->all(),
            'permissions' => $this->getAllPermissions()->pluck('name')->sort()->values()->all(),
            // Delegations, photos and decisions have no tables yet (BE-08, BE-09).
            'active_delegation' => null,
            'photo_url' => null,
            'granted_delegation' => null,
            'badges' => [
                'unread_notifications' => $this->unreadNotifications()->count(),
                'pending_decisions' => 0,
                'sample_requests_new' => null,
            ],
        ];
    }
}
