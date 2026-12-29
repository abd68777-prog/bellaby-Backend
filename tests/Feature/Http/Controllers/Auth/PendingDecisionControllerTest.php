<?php

namespace Tests\Feature\Http\Controllers\Auth;

use App\Enums\PendingDecisionKind;
use App\Enums\SystemRole;
use App\Models\DeviceChangeRequest;
use App\Models\SecurityEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

class PendingDecisionControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/me/pending-decisions';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->freezeSecond();
    }

    private function actingAsRole(SystemRole $role): void
    {
        $this->actingAs(User::factory()->withRole($role)->create(), 'clerk');
    }

    public function test_a_guest_receives_a_401_and_an_agent_a_403(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();

        $this->actingAsRole(SystemRole::Agent);
        $this->getJson(self::URL)->assertForbidden();
    }

    public function test_it_receives_every_kind_with_the_oldest_first(): void
    {
        // A Wednesday: the 24 work hours end on Thursday.
        $this->travelTo(CarbonImmutable::parse('2026-11-25T07:00:00Z'));
        $event = SecurityEvent::factory()->create(['email' => 'stranger@example.com', 'occurred_at' => now()->subHours(2)]);
        $late = DeviceChangeRequest::factory()->create(['created_at' => now()->subHour()]);
        $early = DeviceChangeRequest::factory()->create(['created_at' => now()->subHours(3)]);
        $this->actingAsRole(SystemRole::It);

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.*.ref_id', [$early->id, $event->id, $late->id])
            ->assertJsonPath('data.0', [
                'kind' => 'DEVICE_CHANGE',
                'ref_id' => $early->id,
                'waiting_since' => now()->subHours(3)->toJSON(),
                'delegable' => false,
                'screen' => 'I06',
                'title' => 'طلب تغيير جهاز: '.$early->user->name,
                'requested_by' => ['id' => $early->user_id, 'name' => $early->user->name],
                'meta' => ['new_device_name' => 'Samsung A25'],
                'due_at' => '2026-11-26T04:00:00.000000Z',
            ])
            ->assertJsonPath('data.1.kind', 'SECURITY_EVENT')
            ->assertJsonPath('data.1.title', 'محاولة غير مصرّحة: stranger@example.com')
            ->assertJsonPath('data.1.requested_by', null)
            ->assertJsonPath('data.1.screen', 'I07');
    }

    public function test_decided_records_are_not_listed(): void
    {
        DeviceChangeRequest::factory()->approved()->create();
        DeviceChangeRequest::factory()->rejected()->create();
        SecurityEvent::factory()->handled()->create();
        $this->actingAsRole(SystemRole::It);

        $this->getJson(self::URL)->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);
    }

    public function test_a_role_that_decides_on_neither_kind_receives_an_empty_list(): void
    {
        DeviceChangeRequest::factory()->create();
        SecurityEvent::factory()->create();
        $this->actingAsRole(SystemRole::Accounting);

        $this->getJson(self::URL)->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.last_page', 1);
        $this->getJson(self::URL.'?kind=DEVICE_CHANGE')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_the_kinds_filter_the_list_in_either_notation(): void
    {
        DeviceChangeRequest::factory()->create();
        SecurityEvent::factory()->create();
        $this->actingAsRole(SystemRole::It);

        $this->getJson(self::URL.'?kind=SECURITY_EVENT')->assertJsonPath('data.*.kind', ['SECURITY_EVENT']);
        $this->getJson(self::URL.'?kind[]=DEVICE_CHANGE')->assertJsonPath('data.*.kind', ['DEVICE_CHANGE']);
        $this->getJson(self::URL.'?kind=DEVICE_CHANGE&kind=SECURITY_EVENT')->assertJsonPath('meta.total', 2);
        $this->getJson(self::URL.'?kind=STOCK_COUNT')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_the_next_page_keeps_every_kind(): void
    {
        DeviceChangeRequest::factory()->create(['created_at' => now()->subHour()]);
        SecurityEvent::factory()->create();
        $this->actingAsRole(SystemRole::It);

        $next = $this->getJson(self::URL.'?per_page=1&kind=DEVICE_CHANGE&kind=SECURITY_EVENT')
            ->assertJsonPath('data.*.kind', ['DEVICE_CHANGE'])
            ->json('links.next');

        $this->getJson($next)->assertOk()->assertJsonPath('data.*.kind', ['SECURITY_EVENT'])->assertJsonPath('meta.total', 2);
    }

    public function test_an_unknown_kind_receives_a_422(): void
    {
        $this->withoutContractCheck();
        $this->actingAsRole(SystemRole::It);

        $this->getJson(self::URL.'?kind=NOTHING')->assertUnprocessable()->assertJsonValidationErrors('kind.0');
    }

    public function test_the_page_is_loaded_without_a_query_per_record(): void
    {
        DeviceChangeRequest::factory()->count(5)->create();
        $this->actingAsRole(SystemRole::It);
        $this->getJson(self::URL);

        $this->expectsDatabaseQueryCount(10);
        $this->getJson(self::URL)->assertJsonCount(5, 'data');
    }

    public function test_the_kinds_have_the_contracts_values_and_labels(): void
    {
        $kind = Yaml::parseFile(base_path('docs/openapi.yml'))['components']['schemas']['PendingDecision']['properties']['kind'];

        $this->assertSame($kind['enum'], array_column(PendingDecisionKind::cases(), 'value'));
        $this->assertSame($kind['x-enum-labels'], array_column(PendingDecisionKind::options(), 'label', 'value'));
    }
}
