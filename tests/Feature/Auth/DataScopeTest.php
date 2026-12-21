<?php

namespace Tests\Feature\Auth;

use App\Auth\DataScope;
use App\Enums\SystemRole;
use App\Enums\UserType;
use App\Models\Agent;
use App\Models\Governorate;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DataScopeTest extends TestCase
{
    use RefreshDatabase;

    private Governorate $aleppo;

    private Governorate $homs;

    private User $aleppoRep;

    private User $homsRep;

    private Agent $agency;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        [$this->aleppo, $this->homs] = Governorate::factory()->count(2)->create()->all();
        $this->aleppoRep = User::factory()->rep()->hasAttached($this->aleppo)->create();
        $this->homsRep = User::factory()->rep()->hasAttached($this->homs)->create();
        $this->agency = Agent::factory()->create();
        Agent::factory()->create();
    }

    public function test_a_representative_sees_their_own_records_and_governorates(): void
    {
        $this->assertScope($this->aleppoRep, reps: [$this->aleppoRep], agents: [], governorates: [$this->aleppo]);
    }

    public function test_a_supervisor_sees_the_representatives_of_their_governorates(): void
    {
        $supervisor = User::factory()->withRole(SystemRole::Supervisor)->hasAttached($this->aleppo)->create();

        $this->assertScope($supervisor, reps: [$this->aleppoRep], agents: [], governorates: [$this->aleppo]);
    }

    public function test_a_supervisor_without_governorates_sees_nothing(): void
    {
        $this->assertScope(User::factory()->withRole(SystemRole::Supervisor)->create(), reps: [], agents: [], governorates: []);
    }

    public function test_an_agent_sees_their_agency_only(): void
    {
        $agent = User::factory()->withRole(SystemRole::Agent)->hasAttached($this->homs)->create(['agent_id' => $this->agency->id]);

        $this->assertScope($agent, reps: [], agents: [$this->agency], governorates: [$this->homs]);
    }

    public function test_an_agent_without_an_agency_sees_nothing(): void
    {
        $this->assertScope(User::factory()->withRole(SystemRole::Agent)->create(), reps: [], agents: [], governorates: []);
    }

    public function test_other_system_roles_see_everything_even_with_a_governorate(): void
    {
        $manager = User::factory()->withRole(SystemRole::ScientificManager)->hasAttached($this->aleppo)->create();

        $this->assertScope(
            $manager,
            reps: [$this->aleppoRep, $this->homsRep],
            agents: Agent::query()->get()->all(),
            governorates: [$this->aleppo, $this->homs],
        );
    }

    public function test_a_custom_role_is_limited_by_the_users_governorates(): void
    {
        Role::create(['name' => 'coordinator', 'label' => 'Coordinator', 'platform' => UserType::Web]);
        $coordinator = User::factory()->hasAttached($this->homs)->create()->assignRole('coordinator');

        $this->assertScope($coordinator, reps: [$this->homsRep], agents: [], governorates: [$this->homs]);
    }

    /**
     * @param  list<User>  $reps
     * @param  list<Agent>  $agents
     * @param  list<Governorate>  $governorates
     */
    private function assertScope(User $user, array $reps, array $agents, array $governorates): void
    {
        $scope = DataScope::of($user);
        $repQuery = User::query()->where('type', UserType::Rep);
        $agentQuery = Agent::query();
        $governorateQuery = Governorate::query();

        $scope->limitByRep($repQuery, 'id');
        $scope->limitByAgent($agentQuery, 'id');
        $scope->limitByGovernorate($governorateQuery, 'id');

        $this->assertSame(array_column($reps, 'id'), $repQuery->orderBy('id')->pluck('id')->all());
        $this->assertSame(array_column($agents, 'id'), $agentQuery->orderBy('id')->pluck('id')->all());
        $this->assertSame(array_column($governorates, 'id'), $governorateQuery->orderBy('id')->pluck('id')->all());
    }
}
