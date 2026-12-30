<?php

namespace Tests\Feature\Http\Controllers\Dashboards;

use App\Enums\SystemRole;
use App\Models\AgentReturn;
use App\Models\DamageReport;
use App\Models\MonthClosing;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class ExecutiveDashboardTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/dashboard/executive';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->withRole(SystemRole::Executive)->create(), 'clerk');
    }

    public function test_only_the_executive_opens_it(): void
    {
        Auth::forgetGuards();
        $this->getJson(self::URL.'?month=2027-03')->assertUnauthorized();

        $this->actingAs(User::factory()->withRole(SystemRole::SalesManager)->create(), 'clerk');
        $this->getJson(self::URL.'?month=2027-03')->assertForbidden();
    }

    public function test_it_takes_a_month_that_has_begun(): void
    {
        $this->getJson(self::URL)->assertUnprocessable()->assertJsonValidationErrors('month');
        $this->getJson(self::URL.'?month=2027-3')->assertUnprocessable()->assertJsonValidationErrors('month');
        $this->getJson(self::URL.'?month=2027-04')->assertUnprocessable()->assertJsonPath('code', 'month_in_future');
    }

    public function test_it_says_where_the_month_stands(): void
    {
        $this->getJson(self::URL.'?month=2027-03')->assertOk()
            ->assertJsonPath('data.month_status', 'OPEN')
            ->assertJsonPath('data.is_final', false)
            ->assertJsonPath('data.expenses.lines.*.category.name', ['عينات ومواد', 'المواصلات'])
            ->assertJsonPath('data.expenses.lines.*.actual', ['0.00', null])
            ->assertJsonPath('data.expenses.locked', false);
        $this->getJson(self::URL.'?month=2027-02')->assertOk()->assertJsonPath('data.month_status', 'WAITING')->assertJsonPath('data.is_final', false);

        MonthClosing::factory()->create(['month' => '2027-02']);
        $this->getJson(self::URL.'?month=2027-02')->assertOk()
            ->assertJsonPath('data.month_status', 'CLOSED')
            ->assertJsonPath('data.is_final', true)
            ->assertJsonPath('data.expenses.locked', true);
    }

    public function test_it_tells_since_when_the_oldest_decision_waits(): void
    {
        $url = self::URL.'?month=2027-03';
        $this->getJson($url)->assertOk()->assertJsonPath('data.pending_decisions', ['count' => 0, 'oldest_waiting_since' => null]);

        AgentReturn::factory()->create(['created_at' => '2027-03-05 07:00:00']);
        DamageReport::factory()->create(['created_at' => '2027-03-04 07:00:00']);

        $this->getJson($url)->assertOk()->assertJsonPath('data.pending_decisions', ['count' => 2, 'oldest_waiting_since' => '2027-03-04T07:00:00Z']);
    }
}
