<?php

namespace Tests\Feature\Http\Middleware;

use App\Enums\SystemRole;
use App\Models\Device;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class EnsurePermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        Route::middleware(['api', 'permission:users.view,reps.view', 'auth:clerk,rep'])
            ->get('/api/v1/permission-test/{device}', fn (Device $device) => $device->id);
    }

    public function test_any_one_of_the_permissions_is_enough(): void
    {
        $url = '/api/v1/permission-test/'.Device::factory()->create()->id;

        $this->actingAs(User::factory()->withRole(SystemRole::It)->create())->get($url)->assertOk();
        $this->actingAs(User::factory()->withRole(SystemRole::Supervisor)->create())->get($url)->assertOk();
    }

    public function test_a_user_with_none_of_them_receives_a_403_even_for_a_record_that_does_not_exist(): void
    {
        $legal = User::factory()->withRole(SystemRole::Legal)->create();

        $this->actingAs($legal)
            ->get('/api/v1/permission-test/999')
            ->assertForbidden()
            ->assertJsonPath('code', 'forbidden');
    }

    public function test_a_user_without_a_role_receives_a_403(): void
    {
        $this->actingAs(User::factory()->create())->get('/api/v1/permission-test/999')->assertForbidden();
    }

    public function test_a_representative_is_admitted_by_the_guard(): void
    {
        $device = Device::factory()->create();

        $this->actingAs($device->user, 'rep')->get('/api/v1/permission-test/'.$device->id)->assertOk();
    }

    public function test_a_guest_receives_a_401(): void
    {
        $this->get('/api/v1/permission-test/999')->assertUnauthorized();
    }
}
