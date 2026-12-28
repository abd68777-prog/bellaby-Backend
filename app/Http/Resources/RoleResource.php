<?php

namespace App\Http\Resources;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `Role`.
 *
 * @mixin Role
 */
class RoleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing('permissions');

        // A list counts them for all its roles at once.
        if (! $this->hasAttribute('users_count')) {
            $this->resource->loadCount('users');
        }

        $delegable = $this->permissions->filter(fn (Permission $permission): bool => $permission->is_delegable)->pluck('name');

        return [
            'id' => $this->id,
            'key' => $this->name,
            'name' => $this->label,
            'platform' => $this->platform,
            'job_description' => $this->job_description,
            'is_system' => $this->is_system,
            'users_count' => $this->users_count,
            'permissions' => $this->permissionKeys(),
            'delegable_permissions' => $delegable->sort()->values()->all(),
        ];
    }
}
