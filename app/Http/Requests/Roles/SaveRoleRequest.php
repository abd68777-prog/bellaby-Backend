<?php

namespace App\Http\Requests\Roles;

use App\Enums\UserType;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The contract's `RoleInput`.
 */
class SaveRoleRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $role = $this->route('role');
        // Only the job description of a system role changes: it may come alone.
        $presence = $role instanceof Role && $role->is_system ? ['sometimes'] : [];

        return [
            'name' => [...$presence, 'required', 'string', 'max:60', Rule::unique(Role::class, 'label')->ignore($role)],
            'platform' => [...$presence, 'required', Rule::enum(UserType::class)],
            'job_description' => ['nullable', 'string', 'max:5000'],
            'permissions' => [...$presence, 'present', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::exists(Permission::class, 'name')],
            'key' => ['string', 'regex:/\A[a-z][a-z0-9_]{2,40}\z/', Rule::unique(Role::class, 'name')->ignore($role)],
        ];
    }
}
