<?php

namespace App\Models;

use App\Enums\UserType;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Spatie\Permission\Models\Role as PackageRole;

/**
 * @property int $id
 * @property string $name The contract's `key`.
 * @property string $label The contract's `name`.
 * @property UserType $platform
 * @property ?string $job_description
 * @property bool $is_system
 * @property ?int $users_count
 * @property Collection<int, Permission> $permissions
 */
class Role extends PackageRole
{
    use Auditable;

    /**
     * The package looks for the model in the guard's provider, which `clerk` has not.
     *
     * @return MorphToMany<User, $this>
     */
    public function users(): MorphToMany
    {
        return $this->morphedByMany(User::class, 'model', 'model_has_roles', 'role_id', 'model_id');
    }

    /**
     * @return list<string>
     */
    public function permissionKeys(): array
    {
        return array_values($this->permissions->pluck('name')->sort()->all());
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return [
            'key' => $this->name,
            'name' => $this->label,
            'platform' => $this->platform,
            'job_description' => $this->job_description,
            'permissions' => $this->permissionKeys(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'platform' => UserType::class,
            'is_system' => 'boolean',
        ];
    }
}
