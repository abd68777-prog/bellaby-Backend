<?php

namespace App\Http\Controllers\Roles;

use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Http\Resources\PermissionResource;
use App\Models\Permission;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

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
            $modules[] = [
                'module' => $module->value,
                'module_label' => $module->label(),
                'permissions' => PermissionResource::collection($byModule->get($module->value, new Collection)),
            ];
        }

        return new JsonResponse(['data' => $modules]);
    }
}
