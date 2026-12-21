<?php

namespace Tests\Feature\Database\Seeders;

use App\Enums\SystemRole;
use App\Enums\UserType;
use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

class RolesAndPermissionsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_roles_and_permissions_are_the_contracts(): void
    {
        $contract = Yaml::parseFile(base_path('docs/openapi.yml'));

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertSame(array_values($contract['x-roles']), Role::query()->where('is_system', true)->orderBy('id')->pluck('label')->all());

        $expected = [];

        foreach ($contract['x-permissions-catalog'] as $permission) {
            sort($permission['roles']);
            $expected[$permission['key']] = [$permission['label'], $permission['roles'], $permission['delegable']];
        }

        $seeded = [];

        foreach (Permission::query()->with('roles')->get() as $permission) {
            $roles = $permission->roles->pluck('label')->all();
            sort($roles);
            $seeded[$permission->name] = [$permission->label, $roles, $permission->is_delegable];
        }

        ksort($expected);
        ksort($seeded);

        $this->assertCount(106, $seeded);
        $this->assertSame($expected, $seeded);
    }

    public function test_seeding_again_restores_system_roles_and_keeps_what_it_added(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $legal = Role::query()->where('name', SystemRole::Legal)->sole();
        $legal->update(['label' => 'Changed', 'job_description' => 'Reviews contracts']);
        $legal->syncPermissions(['users.manage']);
        $custom = Role::query()->create(['name' => 'auditor', 'label' => 'Auditor', 'platform' => UserType::Web]);
        $custom->syncPermissions(['audit.view']);
        Permission::create(['name' => 'dropped.permission', 'label' => 'Dropped']);

        $this->seed(RolesAndPermissionsSeeder::class);

        $legal->refresh();
        $this->assertSame('القانوني', $legal->label);
        $this->assertSame('Reviews contracts', $legal->job_description);
        $this->assertTrue($legal->hasPermissionTo('legal.manage'));
        $this->assertFalse($legal->hasPermissionTo('users.manage'));
        $this->assertSame(['audit.view'], $custom->refresh()->permissions->pluck('name')->all());
        $this->assertFalse($custom->is_system);
        $this->assertSame(106, Permission::query()->count());
    }
}
