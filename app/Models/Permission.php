<?php

namespace App\Models;

use Spatie\Permission\Models\Permission as PackagePermission;

/**
 * @property string $name The contract's `key`.
 * @property string $label
 * @property bool $is_delegable
 */
class Permission extends PackagePermission
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_delegable' => 'boolean',
        ];
    }
}
