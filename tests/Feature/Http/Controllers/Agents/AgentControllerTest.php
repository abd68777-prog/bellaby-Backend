<?php

namespace Tests\Feature\Http\Controllers\Agents;

use App\Actions\StockLedger;
use App\Enums\AuditAction;
use App\Enums\BatchStatus;
use App\Enums\StockHoldKind;
use App\Enums\StockMovementRefType;
use App\Enums\SystemRole;
use App\Enums\UserType;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Governorate;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Http\Controllers\Stock\StockTestCase;

class AgentControllerTest extends StockTestCase
{
    private const string URL = '/api/v1/agents';

    private Agent $agent;

    private Governorate $aleppo;

    private User $sales;

    protected function setUp(): void
    {
        parent::setUp();

        $this->agent = Agent::query()->sole();
        $this->aleppo = Governorate::factory()->create(['name' => 'حلب']);
        $this->sales = User::factory()->withRole(SystemRole::SalesManager)->create();
        $this->signIn($this->sales);
    }

    public function test_a_guest_receives_a_401(): void
    {
        Auth::forgetGuards();

        $this->getJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL)->assertUnauthorized();
        $this->getJson(self::URL.'/1')->assertUnauthorized();
        $this->patchJson(self::URL.'/1')->assertUnauthorized();
        $this->getJson(self::URL.'/1/overview')->assertUnauthorized();
    }

    public function test_accounting_reads_the_files_and_receives_a_403_on_changes(): void
    {
        $this->signIn(User::factory()->withRole(SystemRole::Accounting)->create());

        $this->getJson(self::URL)->assertOk();
        $this->getJson(self::URL."/{$this->agent->id}/overview")->assertOk();
        $this->postJson(self::URL)->assertForbidden();
        $this->patchJson(self::URL."/{$this->agent->id}")->assertForbidden();

        $this->signIn($this->logistics);
        $this->getJson(self::URL)->assertForbidden();
    }

    public function test_an_agent_is_added_with_its_location_and_a_201(): void
    {
        $response = $this->add(['governorate_ids' => [$this->aleppo->id], 'address' => 'الجميلية'])->assertCreated()
            ->assertJsonPath('data.name', 'وكالة الشمال')
            ->assertJsonPath('data.user', null)
            ->assertJsonPath('data.governorates.0.name', 'حلب')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.show_on_site', false)
            ->assertJsonPath('data.stock_total', 0)
            ->assertJsonPath('data.sales_value_month', '0.00')
            ->assertJsonPath('data.unpaid_value', '0.00');

        $agent = Agent::query()->findOrFail($response->json('data.id'));
        $this->assertSame($agent->location?->id, $response->json('data.location_id'));
        $this->assertSame(AuditAction::AgentCreate, AuditLog::query()->sole()->action);
    }

    public function test_missing_or_bad_fields_receive_a_422(): void
    {
        $this->postJson(self::URL)->assertUnprocessable()->assertJsonValidationErrors(['name', 'contact_name', 'phone']);
        $this->add(['phone' => '0933', 'governorate_ids' => [999]])->assertUnprocessable()
            ->assertJsonValidationErrors(['phone', 'governorate_ids.0']);
        $this->patchJson(self::URL."/{$this->agent->id}", ['name' => ''])->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_a_change_keeps_what_was_not_sent_and_is_logged_once(): void
    {
        $url = self::URL."/{$this->agent->id}";
        $this->patchJson($url, ['governorate_ids' => [$this->aleppo->id]])->assertOk()->assertJsonPath('data.governorates.0.id', $this->aleppo->id);
        $this->patchJson($url, ['address' => 'المزة'])->assertOk()
            ->assertJsonPath('data.address', 'المزة')
            ->assertJsonPath('data.governorates.0.id', $this->aleppo->id)
            ->assertJsonPath('data.user.id', $this->agentUser->id);
        $this->patchJson($url, ['address' => 'المزة', 'governorate_ids' => [$this->aleppo->id]])->assertOk();

        $logs = AuditLog::query()->where('action', AuditAction::AgentUpdate)->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertSame([$this->aleppo->id], $logs[0]->after['governorate_ids']);
    }

    public function test_an_inactive_agent_is_sent_nothing_until_it_is_back(): void
    {
        $batch = $this->batch('milk');
        $this->receive($batch, $this->warehouse, 10);
        $send = function () use ($batch): TestResponse {
            $this->signIn($this->logistics);

            return $this->postJson('/api/v1/transfers', [
                'from_location_id' => $this->warehouse->id,
                'to_location_id' => $this->store->id,
                'lines' => [['item_id' => $batch->item_id, 'batch_id' => $batch->id, 'quantity' => 1]],
            ]);
        };
        $setActive = function (bool $active): void {
            $this->signIn($this->sales);
            $this->patchJson(self::URL."/{$this->agent->id}", ['is_active' => $active])->assertOk()->assertJsonPath('data.is_active', $active);
        };
        $onItsWay = $send()->assertCreated()->json('data.id');

        $setActive(false);
        $send()->assertUnprocessable()->assertJsonValidationErrors('to_location_id');
        // What was on its way can still be confirmed.
        $this->signIn($this->agentUser);
        $this->postJson("/api/v1/transfers/{$onItsWay}/receive")->assertOk();

        $setActive(true);
        $send()->assertCreated();
    }

    public function test_a_deactivation_reason_is_kept_until_the_agent_is_back(): void
    {
        $url = self::URL."/{$this->agent->id}";

        // Without `is_active = false` it says nothing about an active agent.
        $this->patchJson($url, ['deactivation_reason' => 'x'])->assertOk()->assertJsonPath('data.deactivation_reason', null);
        $this->patchJson($url, ['is_active' => false, 'deactivation_reason' => 'انتهى العقد'])->assertOk()->assertJsonPath('data.deactivation_reason', 'انتهى العقد');
        $this->patchJson($url, ['address' => 'المزة'])->assertOk()->assertJsonPath('data.deactivation_reason', 'انتهى العقد');
        $this->patchJson($url, ['is_active' => true])->assertOk()->assertJsonPath('data.deactivation_reason', null);

        $this->add(['is_active' => false, 'deactivation_reason' => 'x'])->assertCreated()->assertJsonPath('data.deactivation_reason', 'x');
        $this->add(['name' => 'ب', 'deactivation_reason' => 'x'])->assertCreated()->assertJsonPath('data.deactivation_reason', null);
    }

    public function test_an_agent_added_as_inactive_has_an_inactive_location(): void
    {
        $id = $this->add(['is_active' => false])->assertCreated()->json('data.id');

        $this->assertFalse(Agent::query()->findOrFail($id)->location?->is_active);
    }

    public function test_the_agents_are_listed_by_name_and_filtered_with_their_stock(): void
    {
        $this->agent->governorates()->attach($this->aleppo);
        $other = Agent::factory()->create(['name' => 'أ', 'contact_name' => 'رامي', 'is_active' => false]);
        $batch = $this->batch('milk');
        $this->receive($batch, $this->store, 10);
        app(StockLedger::class)->hold($this->store, $batch, 3, StockHoldKind::Damage, StockMovementRefType::DamageReport, 1);
        $ids = fn (string $query): array => $this->getJson(self::URL.$query)->assertOk()->json('data.*.id');

        $this->assertSame([$other->id, $this->agent->id], $ids(''));
        $this->assertSame([$this->agent->id, $other->id], $ids('?sort=-name'));
        $this->assertSame([$other->id], $ids('?is_active=false'));
        $this->assertSame([$this->agent->id], $ids("?governorate_id={$this->aleppo->id}"));
        $this->assertSame([$other->id], $ids('?q='.urlencode('رامي')));
        $this->getJson(self::URL."/{$this->agent->id}")->assertOk()->assertJsonPath('data.stock_total', 7);
    }

    public function test_the_list_takes_no_more_queries_for_more_agents(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::URL)->assertOk();

            return count(DB::getQueryLog());
        };
        $count();
        $before = $count();
        Agent::factory()->count(3)->create();

        $this->assertSame($before, $count());
    }

    public function test_the_overview_counts_each_tab(): void
    {
        $batch = $this->batch('milk');
        $this->receive($batch, $this->store, 10);
        $batch->update(['status' => BatchStatus::Suspended]);
        $other = $this->batch('oil');
        $this->receive($other, $this->warehouse, 5);
        $this->signIn($this->logistics);
        $this->postJson('/api/v1/transfers', [
            'from_location_id' => $this->warehouse->id,
            'to_location_id' => $this->store->id,
            'lines' => [['item_id' => $other->item_id, 'batch_id' => $other->id, 'quantity' => 2]],
        ])->assertCreated();
        $this->signIn($this->sales);

        $this->getJson(self::URL."/{$this->agent->id}/overview")->assertOk()
            ->assertJsonPath('data.agent.id', $this->agent->id)
            ->assertJsonPath('data.transfers.in_transit_count', 1)
            ->assertJsonCount(1, 'data.transfers.latest')
            ->assertJsonPath('data.balance', ['lines_count' => 1, 'total_quantity' => 10, 'suspended_quantity' => 10])
            ->assertJsonPath('data.deliveries.month_count', 0)
            ->assertJsonPath('data.receivables.due_value', '0.00');
    }

    public function test_an_unknown_agent_or_one_out_of_scope_receives_a_404(): void
    {
        $this->getJson(self::URL.'/999')->assertNotFound();
        $this->getJson(self::URL.'/999/overview')->assertNotFound();
        $this->patchJson(self::URL.'/999', ['name' => 'x'])->assertNotFound();

        // An agency's account holds the permission only through a custom role.
        $own = User::factory()->withRole(SystemRole::SalesManager)->create(['agent_id' => Agent::factory()->create()->id]);
        $this->signIn($own);
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.*.id', [$own->agent_id]);
        $this->getJson(self::URL."/{$this->agent->id}")->assertNotFound();
    }

    public function test_a_custom_role_limited_to_governorates_sees_the_agents_working_there(): void
    {
        $this->agent->governorates()->attach($this->aleppo);
        $elsewhere = Agent::factory()->create();
        $elsewhere->governorates()->attach(Governorate::factory()->create());
        $role = Role::create(['name' => 'coordinator', 'label' => 'Coordinator', 'platform' => UserType::Web]);
        $role->givePermissionTo('agents.view');
        $viewer = User::factory()->hasAttached($this->aleppo)->create();
        $viewer->assignRole($role);
        $this->signIn($viewer);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.*.id', [$this->agent->id]);
        $this->getJson(self::URL."/{$elsewhere->id}")->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return TestResponse<Response>
     */
    private function add(array $fields = []): TestResponse
    {
        return $this->postJson(self::URL, ['name' => 'وكالة الشمال', 'contact_name' => 'ليلى', 'phone' => '+963933000111', ...$fields]);
    }
}
