<?php

namespace App\Models;

use App\Enums\UserType;
use Spatie\Permission\Models\Role as PackageRole;

/**
 * @property string $name The contract's `key`.
 * @property string $label The contract's `name`.
 * @property UserType $platform
 * @property ?string $job_description
 * @property bool $is_system
 */
class Role extends PackageRole
{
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
