<?php

namespace App\Http\Resources;

use App\Models\Governorate;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `User`.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $device = $this->boundDevice();

        return [
            ...self::identity($this->resource),
            'is_active' => ! $this->isDeactivated(),
            'last_login_at' => null,
            'last_sync_at' => $device?->last_sync_at,
            'created_at' => $this->created_at,
            // Stock places and visits have no tables yet.
            'location_id' => null,
            'today_session' => null,
            'today_visits_count' => null,
            'device' => $device === null ? null : [
                'device_name' => $device->name,
                'bound_at' => $device->bound_at,
                'app_version' => $device->app_version,
            ],
            'deactivation_reason' => null,
            'deactivated_at' => $this->deactivated_at,
        ];
    }

    /**
     * The fields that the contract's `User` and `Me` share.
     *
     * @return array<string, mixed>
     */
    public static function identity(User $user): array
    {
        $user->loadMissing(['roles', 'governorates', 'manager', 'agent']);
        $role = $user->roles->first();

        return [
            'id' => $user->id,
            'name' => $user->name,
            'type' => $user->type,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $role === null ? null : ['id' => $role->id, 'key' => $role->name, 'name' => $role->label],
            'department' => $user->department,
            'is_department_head' => $user->is_department_head,
            'manager' => $user->manager?->only(['id', 'name']),
            'agent' => $user->agent?->only(['id', 'name']),
            'governorates' => $user->governorates->map(fn (Governorate $governorate): array => $governorate->only(['id', 'name']))->all(),
        ];
    }
}
