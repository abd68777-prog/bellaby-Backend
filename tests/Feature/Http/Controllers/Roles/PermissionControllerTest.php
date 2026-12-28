<?php

namespace Tests\Feature\Http\Controllers\Roles;

use App\Enums\SystemRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/permissions';

    public function test_every_permission_is_listed_once_in_a_module(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->withRole(SystemRole::It)->create(), 'clerk');

        $modules = $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.0.module', 'users_it')
            ->assertJsonPath('data.0.module_label', 'المستخدمون وتقنية المعلومات')
            ->assertJsonFragment(['key' => 'stock_counts.approve', 'label' => 'اعتماد الجرد', 'delegable' => true])
            ->json('data');

        $keys = array_merge(...array_map(fn (array $module): array => array_column($module['permissions'], 'key'), $modules));
        $this->assertCount(106, $keys);
        $this->assertCount(106, array_unique($keys));
        $this->assertNotContains([], array_column($modules, 'permissions'));
    }

    public function test_a_guest_receives_a_401_and_other_roles_a_403(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->getJson(self::URL)->assertUnauthorized();
        $this->actingAs(User::factory()->withRole(SystemRole::Legal)->create(), 'clerk')->getJson(self::URL)->assertForbidden();
    }
}
