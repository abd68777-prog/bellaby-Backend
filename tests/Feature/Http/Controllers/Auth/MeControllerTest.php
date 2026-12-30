<?php

namespace Tests\Feature\Http\Controllers\Auth;

use App\Enums\BlockType;
use App\Enums\Department;
use App\Enums\SecurityEventKind;
use App\Enums\SystemRole;
use App\Enums\UserType;
use App\Models\Agent;
use App\Models\Block;
use App\Models\Device;
use App\Models\DeviceChangeRequest;
use App\Models\Governorate;
use App\Models\Role;
use App\Models\SecurityEvent;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\ClerkInstance;
use Tests\TestCase;

class MeControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function user(SystemRole $role): User
    {
        return User::factory()->withRole($role)->create();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function urls(): array
    {
        return [
            'me' => ['/api/v1/me'],
            'profile' => ['/api/v1/me/profile'],
            'assignees' => ['/api/v1/me/assignees'],
        ];
    }

    #[DataProvider('urls')]
    public function test_a_guest_receives_a_401(string $url): void
    {
        $this->getJson($url)->assertUnauthorized();
    }

    public function test_a_web_user_receives_their_role_scope_and_permissions(): void
    {
        $manager = $this->user(SystemRole::ScientificManager);
        $governorate = Governorate::factory()->create();
        $supervisor = User::factory()->withRole(SystemRole::Supervisor)->hasAttached($governorate)->create([
            'department' => Department::cases()[0],
            'is_department_head' => true,
            'manager_id' => $manager->id,
        ]);

        $permissions = $this->actingAs($supervisor, 'clerk')->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('data.id', $supervisor->id)
            ->assertJsonPath('data.role.key', 'supervisor')
            ->assertJsonPath('data.is_department_head', true)
            ->assertJsonPath('data.manager', ['id' => $manager->id, 'name' => $manager->name])
            ->assertJsonPath('data.governorates.0.id', $governorate->id)
            ->json('data.permissions');

        $this->assertContains('daily_reports.rate', $permissions);
        $this->assertNotContains('users.manage', $permissions);
    }

    public function test_an_agent_receives_their_agency_with_its_governorates(): void
    {
        $governorate = Governorate::factory()->create();
        $agency = Agent::factory()->hasAttached($governorate)->create();
        $agent = User::factory()->withRole(SystemRole::Agent)->create(['agent_id' => $agency->id]);

        $this->actingAs($agent, 'clerk')->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('data.agent.id', $agency->id)
            ->assertJsonPath('data.agent.governorates.0.id', $governorate->id);
    }

    public function test_the_badge_counts_what_the_user_may_decide(): void
    {
        DeviceChangeRequest::factory()->create();
        SecurityEvent::factory()->create();

        $this->actingAs($this->user(SystemRole::It), 'clerk')->getJson('/api/v1/me')->assertJsonPath('data.badges.pending_decisions', 2);
        $this->actingAs($this->user(SystemRole::Legal), 'clerk')->getJson('/api/v1/me')->assertJsonPath('data.badges.pending_decisions', 0);
    }

    public function test_the_badge_is_zero_for_whoever_may_not_open_the_inbox(): void
    {
        DeviceChangeRequest::factory()->create();
        $role = Role::query()->create(['name' => 'phone_keeper', 'label' => 'Phone keeper', 'platform' => UserType::Web, 'is_system' => false]);
        $user = User::factory()->create()->assignRole($role->givePermissionTo('devices.manage'));

        $this->actingAs($user, 'clerk')->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.badges.pending_decisions', 0);
    }

    public function test_an_unknown_email_receives_a_403_and_leaves_a_security_event(): void
    {
        $clerk = new ClerkInstance;
        $clerk->addUser('user_1', 'stranger@example.com');

        $this->withToken($clerk->token('user_1'))->getJson('/api/v1/me')->assertForbidden()->assertJsonPath('code', 'account_not_provisioned');

        $this->assertDatabaseHas('security_events', ['kind' => SecurityEventKind::UnknownEmail, 'email' => 'stranger@example.com']);
    }

    public function test_a_blocked_email_receives_a_403(): void
    {
        $clerk = new ClerkInstance;
        $clerk->addUser('user_1', 'amal@example.com');
        Block::factory()->create(['type' => BlockType::Email, 'value' => 'amal@example.com']);

        $this->withToken($clerk->token('user_1'))->getJson('/api/v1/me')->assertForbidden()->assertJsonPath('code', 'email_blocked');
    }

    public function test_a_representative_reads_me_and_their_profile_in_the_app(): void
    {
        $rep = User::factory()->rep()->withRole(SystemRole::Rep)->create();
        $device = Device::factory()->for($rep)->create(['name' => 'Samsung A25']);
        Role::findByName(SystemRole::Rep->value)->update(['job_description' => 'زيارة الأطباء']);
        $this->withToken($device->issueToken()->plainTextToken);

        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.type', 'REP')->assertJsonPath('data.phone', $rep->phone);
        $this->getJson('/api/v1/me/profile')->assertOk()
            ->assertJsonPath('data.user.id', $rep->id)
            ->assertJsonPath('data.user.device.device_name', 'Samsung A25')
            ->assertJsonPath('data.job_description', 'زيارة الأطباء');
        $this->getJson('/api/v1/me/assignees')->assertUnauthorized();
    }

    public function test_the_own_profile_never_shows_the_contract(): void
    {
        $this->actingAs($this->user(SystemRole::Executive), 'clerk')->getJson('/api/v1/me/profile')->assertOk()
            ->assertJsonPath('data.contract', null)
            ->assertJsonPath('data.user.device', null)
            ->assertJsonPath('data.user.is_active', true);
    }

    public function test_a_manager_may_assign_tasks_to_their_active_direct_team_only(): void
    {
        $manager = $this->user(SystemRole::ScientificManager);
        $supervisor = User::factory()->create(['name' => 'Omar', 'manager_id' => $manager->id]);
        $rep = User::factory()->rep()->create(['name' => 'Amal', 'manager_id' => $manager->id]);
        User::factory()->rep()->create(['manager_id' => $supervisor->id]);
        User::factory()->deactivated()->create(['manager_id' => $manager->id]);

        $this->actingAs($manager, 'clerk')->getJson('/api/v1/me/assignees')->assertOk()
            ->assertExactJson(['data' => [['id' => $rep->id, 'name' => 'Amal'], ['id' => $supervisor->id, 'name' => 'Omar']]]);
        $this->actingAs($this->user(SystemRole::Monitoring), 'clerk')->getJson('/api/v1/me/assignees')->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_the_executive_may_assign_tasks_to_every_other_active_user(): void
    {
        $executive = $this->user(SystemRole::Executive);
        $users = User::factory()->count(2)->create();
        User::factory()->deactivated()->create();
        // An agent's account is not an employee's.
        User::factory()->create(['agent_id' => Agent::factory()]);

        $ids = $this->actingAs($executive, 'clerk')->getJson('/api/v1/me/assignees')->assertOk()->json('data.*.id');

        $this->assertEqualsCanonicalizing($users->modelKeys(), $ids);
    }
}
