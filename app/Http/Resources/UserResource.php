<?php

namespace App\Http\Resources;

use App\Models\Agent;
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
        $this->resource->loadMissing('currentDevice');
        $device = $this->currentDevice;

        return [
            ...self::identity($this->resource),
            'is_active' => ! $this->isDeactivated(),
            'last_login_at' => $this->last_login_at,
            'last_sync_at' => $device?->last_sync_at,
            'created_at' => $this->created_at,
            // Filled where the places are loaded: one account, or `include=location`.
            'location_id' => $this->resource->relationLoaded('stockLocation') ? ($this->stockLocation->id ?? $this->agent?->location?->id) : null,
            // Visits have no tables yet.
            'today_session' => null,
            'today_visits_count' => null,
            'device' => $device === null ? null : [
                'device_name' => $device->name,
                'bound_at' => $device->bound_at,
                'app_version' => $device->app_version,
            ],
            'deactivation_reason' => $this->deactivation_reason,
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
        $user->loadMissing(['roles', 'governorates', 'manager', 'agent.governorates']);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'type' => $user->type,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => self::role($user),
            'department' => $user->department,
            'is_department_head' => $user->is_department_head,
            'manager' => $user->manager?->only(['id', 'name']),
            'agent' => $user->agent === null ? null : [
                'id' => $user->agent->id,
                'name' => $user->agent->name,
                'governorates' => self::governorates($user->agent),
            ],
            'governorates' => self::governorates($user),
        ];
    }

    /**
     * @return ?array{id: int, key: string, name: string}
     */
    public static function role(User $user): ?array
    {
        $role = $user->roles->first();

        return $role === null ? null : ['id' => $role->id, 'key' => $role->name, 'name' => $role->label];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function governorates(User|Agent $owner): array
    {
        return $owner->governorates->map(fn (Governorate $governorate): array => $governorate->only(['id', 'name']))->all();
    }
}
