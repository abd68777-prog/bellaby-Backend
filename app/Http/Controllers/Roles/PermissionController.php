<?php

namespace App\Http\Controllers\Roles;

use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Models\Permission;
use Illuminate\Http\JsonResponse;

class PermissionController extends Controller
{
    /**
     * Every permission, by module.
     */
    public function __invoke(): JsonResponse
    {
        $byModule = Permission::query()->orderBy('name')->get()
            ->groupBy(fn (Permission $permission): string => PermissionModule::of($permission->name)->value);

        $modules = [];

        foreach (PermissionModule::cases() as $module) {
            $permissions = [];

            foreach ($byModule->get($module->value, []) as $permission) {
                $permissions[] = ['key' => $permission->name, 'label' => $permission->label, 'delegable' => $permission->is_delegable];
            }

            $modules[] = ['module' => $module->value, 'module_label' => $module->label(), 'permissions' => $permissions];
        }

        return new JsonResponse(['data' => $modules]);
    }
}
