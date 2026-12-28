<?php

namespace Tests\Feature\Http\Controllers\Users;

use App\Enums\AuditAction;
use App\Enums\SystemRole;
use App\Models\Device;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\Fixtures\ClerkInstance;
use Tests\TestCase;

class UserActivationControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $it;

    private User $rep;

    private Device $device;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->freezeSecond();
        $this->it = User::factory()->withRole(SystemRole::It)->create();
        $this->rep = User::factory()->rep()->withRole(SystemRole::Rep)->create();
        $this->device = Device::factory()->for($this->rep)->create(['name' => 'Samsung A25', 'push_token' => 'ExponentPushToken[x]']);
    }

    private function url(string $page): string
    {
        return "/api/v1/users/{$this->rep->id}/{$page}";
    }

    public function test_a_guest_receives_a_401_and_other_roles_a_403(): void
    {
        $this->getJson($this->url('deactivation-preview'))->assertUnauthorized();
        $this->postJson($this->url('deactivate'), ['reason' => 'x'])->assertUnauthorized();
        $this->postJson($this->url('activate'))->assertUnauthorized();

        $this->actingAs(User::factory()->withRole(SystemRole::Executive)->create(), 'clerk');
        $this->getJson($this->url('deactivation-preview'))->assertForbidden();
        $this->postJson($this->url('deactivate'), ['reason' => 'x'])->assertForbidden();
        $this->postJson($this->url('activate'))->assertForbidden();
    }

    public function test_an_unknown_user_receives_a_404(): void
    {
        $this->actingAs($this->it, 'clerk');

        $this->getJson('/api/v1/users/999999/deactivation-preview')->assertNotFound();
        $this->postJson('/api/v1/users/999999/deactivate', ['reason' => 'x'])->assertNotFound();
        $this->postJson('/api/v1/users/999999/activate')->assertNotFound();
    }

    public function test_the_preview_names_the_phone_and_its_last_sync(): void
    {
        $this->device->forceFill(['last_sync_at' => now()])->save();
        $this->actingAs($this->it, 'clerk');

        $this->getJson($this->url('deactivation-preview'))->assertOk()
            ->assertJsonPath('data.last_sync_at', now()->toJSON())
            ->assertJsonPath('data.outcome.0.what', 'الجهاز المربوط: Samsung A25');
        $this->getJson("/api/v1/users/{$this->it->id}/deactivation-preview")->assertOk()->assertJsonPath('data.outcome', []);
    }

    public function test_a_deactivation_unbinds_the_phone_and_ends_the_session(): void
    {
        $token = $this->device->issueToken()->plainTextToken;
        $this->actingAs($this->it, 'clerk');

        $this->postJson($this->url('deactivate'), ['reason' => 'استقالة'])->assertOk()
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.deactivation_reason', 'استقالة')
            ->assertJsonPath('data.deactivated_at', now()->toJSON())
            ->assertJsonPath('data.device', null);

        $this->assertTrue($this->device->refresh()->isRevoked());
        $this->assertNull($this->device->push_token);
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::UserDeactivate, 'entity_id' => $this->rep->id, 'user_id' => $this->it->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::DeviceRevoke, 'entity_id' => $this->device->id]);

        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_a_deactivated_web_user_is_refused_at_once(): void
    {
        $clerk = new ClerkInstance;
        $clerk->addUser('user_1', 'amal@example.com');
        $amal = User::factory()->withRole(SystemRole::Legal)->create(['email' => 'amal@example.com']);
        $token = $clerk->token('user_1');
        $this->withToken($token)->getJson('/api/v1/me')->assertOk();

        $this->actingAs($this->it, 'clerk')->postJson("/api/v1/users/{$amal->id}/deactivate", ['reason' => 'x'])->assertOk();

        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertForbidden()->assertJsonPath('code', 'account_disabled');
    }

    public function test_a_second_deactivation_keeps_the_first_reason(): void
    {
        $this->actingAs($this->it, 'clerk');
        $this->postJson($this->url('deactivate'), ['reason' => 'first'])->assertOk();

        $this->postJson($this->url('deactivate'), ['reason' => 'second'])->assertOk()->assertJsonPath('data.deactivation_reason', 'first');

        $this->assertDatabaseCount('audit_logs', 2);
    }

    public function test_a_deactivation_without_a_reason_or_of_oneself_receives_a_422(): void
    {
        $this->actingAs($this->it, 'clerk');

        $this->postJson($this->url('deactivate'))->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/users/{$this->it->id}/deactivate", ['reason' => 'x'])->assertUnprocessable()
            ->assertJsonValidationErrors(['reason' => 'لا يمكنك تعطيل حسابك.']);

        $this->assertNull($this->it->refresh()->deactivated_at);
    }

    public function test_an_activation_opens_the_account_without_binding_the_phone(): void
    {
        $this->actingAs($this->it, 'clerk');
        $this->postJson($this->url('deactivate'), ['reason' => 'x'])->assertOk();

        $this->postJson($this->url('activate'))->assertOk()
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.deactivation_reason', null)
            ->assertJsonPath('data.device', null);
        $this->postJson($this->url('activate'))->assertOk();

        $this->assertDatabaseCount('audit_logs', 3);
    }
}
