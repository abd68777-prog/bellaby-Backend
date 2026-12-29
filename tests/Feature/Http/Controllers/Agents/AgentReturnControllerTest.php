<?php

namespace Tests\Feature\Http\Controllers\Agents;

use App\Enums\AuditAction;
use App\Enums\BatchStatus;
use App\Enums\DiscrepancySource;
use App\Enums\ListKey;
use App\Enums\NotificationType;
use App\Enums\PendingDecisionKind;
use App\Enums\StockMovementKind;
use App\Enums\SystemRole;
use App\Models\Agent;
use App\Models\AgentReturn;
use App\Models\Batch;
use App\Models\Delegation;
use App\Models\Flag;
use App\Models\ListEntry;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockDiscrepancy;
use App\Models\StockHold;
use App\Models\StockMovement;
use App\Models\User;
use App\Notifications\UserNotification;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Http\Controllers\Stock\StockTestCase;

class AgentReturnControllerTest extends StockTestCase
{
    private const string URL = '/api/v1/agent-returns';

    private User $sales;

    private ListEntry $reason;

    private Agent $agent;

    private Batch $serum;

    private Batch $cream;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sales = User::factory()->withRole(SystemRole::SalesManager)->create();
        $this->reason = ListEntry::factory()->create(['list_key' => ListKey::AgentReturnReasons]);
        $this->agent = Agent::query()->findOrFail($this->agentUser->agent_id);
        $this->serum = $this->batch('serum');
        $this->cream = $this->batch('cream');
        $this->receive($this->serum, $this->store, 100);
        $this->receive($this->cream, $this->store, 50);
        $this->signIn($this->agentUser);
    }

    public function test_a_guest_receives_a_401(): void
    {
        Auth::forgetGuards();

        $this->getJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL)->assertUnauthorized();
        $this->getJson(self::URL.'/1')->assertUnauthorized();
        $this->postJson(self::URL.'/1/decision')->assertUnauthorized();
        $this->postJson(self::URL.'/1/receive')->assertUnauthorized();
    }

    public function test_each_action_receives_a_403_without_its_permission(): void
    {
        $this->postJson(self::URL.'/1/decision')->assertForbidden();
        $this->postJson(self::URL.'/1/receive')->assertForbidden();

        $this->signIn($this->sales);
        $this->postJson(self::URL.'/1/receive')->assertForbidden();

        $this->signIn($this->logistics);
        $this->postJson(self::URL)->assertForbidden();
        $this->postJson(self::URL.'/1/decision')->assertForbidden();

        $this->signIn(User::factory()->withRole(SystemRole::Accounting)->create());
        $this->getJson(self::URL)->assertForbidden();
    }

    public function test_an_agent_asks_with_a_201_and_nothing_is_held_yet(): void
    {
        Notification::fake();

        $response = $this->send([[$this->serum, 10], [$this->cream, 5]], ['note' => 'بضاعة راكدة'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'PENDING')
            ->assertJsonPath('data.agent.name', 'وكالة النور')
            ->assertJsonPath('data.to_location', null)
            ->assertJsonPath('data.reason.id', $this->reason->id)
            ->assertJsonPath('data.lines.0.quantity', 10)
            ->assertJsonPath('data.lines.0.received_quantity', null)
            ->assertJsonPath('data.created_on_behalf_of_agent', false);

        $id = $response->json('data.id');
        $response->assertJsonPath('data.reference', sprintf('ART-%06d', $id));
        $this->assertSame(0, StockHold::query()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::AgentReturnCreate->value, 'entity_id' => $id]);
        $this->assertTold($this->sales, NotificationType::AgentReturnRequested);

        $this->signIn($this->sales);
        $this->getJson('/api/v1/me/pending-decisions')->assertOk()
            ->assertJsonPath('data.0.kind', PendingDecisionKind::AgentReturn->value)
            ->assertJsonPath('data.0.ref_id', $id);
    }

    public function test_the_input_is_checked(): void
    {
        $this->postJson(self::URL)->assertUnprocessable()->assertJsonValidationErrors(['lines']);

        $this->send(changes: ['reason_id' => null])->assertUnprocessable()->assertJsonValidationErrors(['reason_id']);
        $this->send(changes: ['agent_id' => Agent::factory()->create()->id])->assertUnprocessable()->assertJsonValidationErrors(['agent_id']);
        $this->send([[$this->serum, 1], [$this->serum, 1]])->assertUnprocessable()->assertJsonValidationErrors(['lines.1.batch_id']);

        $recall = ListEntry::query()->where(['list_key' => ListKey::AgentReturnReasons, 'system_key' => 'BATCH_RECALL'])->sole();
        $other = ListEntry::factory()->create(['list_key' => ListKey::ReturnReasons]);

        foreach ([$recall->id, $other->id] as $reason) {
            $this->send(changes: ['reason_id' => $reason])->assertUnprocessable()->assertJsonValidationErrors(['reason_id']);
        }

        $this->send([[$this->serum, 101]])->assertUnprocessable()
            ->assertJsonPath('code', 'insufficient_stock')
            ->assertJsonValidationErrors(['lines.0.quantity']);

        $this->assertDatabaseCount('agent_returns', 0);
    }

    public function test_a_suspended_batch_goes_back_because_of_the_recall_and_an_expired_one_goes_too(): void
    {
        $expired = $this->batch('old', '2027-03-01');
        $this->receive($expired, $this->store, 3);
        $this->send([[$expired, 3]])->assertCreated()->assertJsonPath('data.reason.id', $this->reason->id);

        $this->serum->forceFill(['status' => BatchStatus::Suspended])->save();

        $this->send([[$this->serum, 1]], ['reason_id' => null])->assertCreated()->assertJsonPath('data.reason.system_key', 'BATCH_RECALL');
        $this->send([[$this->serum, 1]])->assertCreated()->assertJsonPath('data.reason.system_key', 'BATCH_RECALL');
    }

    public function test_the_same_idempotency_key_asks_once(): void
    {
        $headers = ['Idempotency-Key' => (string) Str::uuid()];

        $this->send(headers: $headers)->assertCreated();
        $this->send(headers: $headers)->assertCreated();

        $this->assertDatabaseCount('agent_returns', 1);
    }

    public function test_a_sales_manager_asks_only_for_an_agent_that_cannot(): void
    {
        $this->signIn($this->sales);
        $this->postAsManager()->assertUnprocessable()->assertJsonValidationErrors(['agent_id']);
        $this->postAsManager(['agent_id' => null])->assertUnprocessable()->assertJsonValidationErrors(['agent_id']);

        $this->agentUser->forceFill(['deactivated_at' => now()])->save();

        $id = $this->postAsManager()->assertCreated()
            ->assertJsonPath('data.status', 'PENDING')
            ->assertJsonPath('data.created_on_behalf_of_agent', true)
            ->assertJsonPath('data.created_by.id', $this->sales->id)
            ->json('data.id');

        // The contract lets them decide on it themselves.
        $this->decide($id, $this->sales)->assertOk()->assertJsonPath('data.status', 'IN_TRANSIT');
    }

    public function test_the_stock_of_an_inactive_agent_file_comes_back_to_the_warehouse(): void
    {
        // Its location is inactive with it.
        $this->agent->update(['is_active' => false]);
        $this->signIn($this->sales);
        $id = $this->postAsManager()->assertCreated()->json('data.id');

        $this->decide($id, $this->sales)->assertOk();
        $this->receiveIt($id)->assertOk();

        $this->assertSame([90, 0], $this->stockOf($this->store, $this->serum));
        $this->assertSame([10, 0], $this->stockOf($this->warehouse, $this->serum));
    }

    public function test_who_asked_for_a_disabled_agent_hears_of_the_refusal(): void
    {
        Notification::fake();
        $this->agentUser->forceFill(['deactivated_at' => now()])->save();
        $this->signIn($this->sales);
        $id = $this->postAsManager()->assertCreated()->json('data.id');
        $executive = User::factory()->withRole(SystemRole::Executive)->create();

        $this->decide($id, $executive, ['decision' => 'REJECTED', 'reason' => 'لاحقاً'])->assertOk();

        $this->assertTold($this->sales, NotificationType::ReturnDecided);
        Notification::assertNotSentTo($this->agentUser, UserNotification::class);
    }

    public function test_approving_puts_the_units_on_their_way_to_the_only_warehouse(): void
    {
        Notification::fake();
        $id = $this->asked([[$this->serum, 10]]);

        $this->decide($id, $this->sales)->assertOk()
            ->assertJsonPath('data.status', 'IN_TRANSIT')
            ->assertJsonPath('data.to_location.id', $this->warehouse->id)
            ->assertJsonPath('data.decided_by.id', $this->sales->id);

        $this->assertSame([100, 10], $this->stockOf($this->store, $this->serum));
        $this->assertTold($this->agentUser, NotificationType::AgentReturnApproved);
        $this->assertTold($this->logistics, NotificationType::AgentReturnApproved);
        $this->signIn(User::factory()->withRole(SystemRole::Executive)->create());
        $this->getJson("/api/v1/batches/{$this->serum->id}/recall-trace")->assertOk()
            ->assertJsonPath('data.holders.0.in_transit', 10)
            ->assertJsonPath('data.holders.0.on_hand', 90);
    }

    public function test_with_several_warehouses_one_has_to_be_named(): void
    {
        $second = Location::factory()->create();
        $closed = Location::factory()->create(['is_active' => false]);
        $id = $this->asked();

        foreach ([[], ['to_location_id' => $closed->id], ['to_location_id' => $this->store->id]] as $body) {
            $this->decide($id, $this->sales, $body)->assertUnprocessable()->assertJsonValidationErrors(['to_location_id']);
        }

        $this->decide($id, $this->sales, ['to_location_id' => $second->id])->assertOk()->assertJsonPath('data.to_location.id', $second->id);
    }

    public function test_approval_fails_when_the_agent_no_longer_has_the_units(): void
    {
        $id = $this->asked([[$this->cream, 5], [$this->serum, 100]]);
        $this->move($this->serum, $this->store, null, 1);

        $this->decide($id, $this->sales)->assertUnprocessable()
            ->assertJsonPath('code', 'insufficient_stock')
            ->assertJsonValidationErrors(['lines.1.quantity']);

        $this->assertSame(0, StockHold::query()->count());
        $this->assertDatabaseHas('agent_returns', ['id' => $id, 'status' => 'PENDING']);
    }

    public function test_refusing_needs_a_reason_and_is_said_once(): void
    {
        Notification::fake();
        $id = $this->asked();

        $this->decide($id, $this->sales, ['decision' => 'REJECTED'])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $this->decide($id, $this->sales, ['decision' => 'REJECTED', 'reason' => 'ليس الآن'])
            ->assertOk()
            ->assertJsonPath('data.status', 'REJECTED')
            ->assertJsonPath('data.to_location', null)
            ->assertJsonPath('data.decision_reason', 'ليس الآن');

        $this->assertSame([100, 0], $this->stockOf($this->store, $this->serum));
        $this->assertTold($this->agentUser, NotificationType::ReturnDecided);
        $this->decide($id, $this->sales)->assertConflict()
            ->assertJsonPath('code', 'already_decided')
            ->assertJsonPath('decided_by.id', $this->sales->id);
    }

    public function test_a_delegate_neither_sees_nor_decides_on_their_own_return(): void
    {
        $executive = User::factory()->withRole(SystemRole::Executive)->create();
        $id = $this->asked();
        Delegation::factory()->create(['delegator_id' => $executive->id, 'delegate_id' => $this->agentUser->id, 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-31']);
        $this->agentUser->givePermissionTo('pending_decisions.view');

        $this->decide($id, $this->agentUser)->assertForbidden()->assertJsonPath('code', 'self_decision_forbidden');
        $this->getJson('/api/v1/me/pending-decisions')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_the_warehouse_receives_everything(): void
    {
        Notification::fake();
        $id = $this->approved([[$this->serum, 10], [$this->cream, 5]]);

        $this->receiveIt($id)->assertOk()
            ->assertJsonPath('data.status', 'RECEIVED')
            ->assertJsonPath('data.received_by.id', $this->logistics->id)
            ->assertJsonPath('data.lines.0.received_quantity', 10)
            ->assertJsonPath('data.lines.1.received_quantity', 5);

        $this->assertSame([90, 0], $this->stockOf($this->store, $this->serum));
        $this->assertSame([10, 0], $this->stockOf($this->warehouse, $this->serum));
        $this->assertSame(2, StockMovement::query()->where('kind', StockMovementKind::AgentReturn)->count());
        $this->assertSame(0, StockDiscrepancy::query()->count());
        $this->assertTold($this->agentUser, NotificationType::AgentReturnReceived);
        $this->assertTold($this->sales, NotificationType::AgentReturnReceived);

        $this->receiveIt($id)->assertConflict()
            ->assertJsonPath('code', 'invalid_status')
            ->assertJsonPath('current_status', 'RECEIVED')
            ->assertJsonPath('changed_by.id', $this->logistics->id);
    }

    public function test_what_did_not_arrive_stays_with_the_agent_as_a_discrepancy(): void
    {
        $id = $this->approved([[$this->serum, 10], [$this->cream, 5]]);
        [$serum, $cream] = AgentReturn::query()->findOrFail($id)->lines->modelKeys();

        $this->receiveIt($id, [['line_id' => $serum, 'actual_quantity' => 8], ['line_id' => $cream, 'actual_quantity' => 0]])
            ->assertOk()
            ->assertJsonPath('data.status', 'RECEIVED')
            ->assertJsonPath('data.lines.0.received_quantity', 8)
            ->assertJsonPath('data.lines.1.received_quantity', 0);

        $this->assertSame([92, 0], $this->stockOf($this->store, $this->serum));
        $this->assertSame([50, 0], $this->stockOf($this->store, $this->cream));
        $this->assertSame([8, 0], $this->stockOf($this->warehouse, $this->serum));
        $this->assertSame(0, StockHold::query()->whereNull('released_at')->count());

        $rows = StockDiscrepancy::query()->orderBy('batch_id')->get();
        $this->assertSame([[10, 8], [5, 0]], $rows->map(fn (StockDiscrepancy $row): array => [$row->expected, $row->actual])->all());
        $this->assertSame([DiscrepancySource::AgentReturn, $this->store->id, $id], [$rows[0]->source, $rows[0]->location_id, $rows[0]->ref_id]);

        $flags = Flag::query()->orderBy('id')->get();
        $this->assertSame([$this->agentUser->id, 'AGENT_RETURN', $id, -2], [$flags[0]->subject_user_id, $flags[0]->details['source'], $flags[0]->details['agent_return_id'], $flags[0]->details['difference']]);
        $this->assertSame($flags->modelKeys(), $rows->pluck('flag_id')->all());

        $this->signIn($this->logistics);
        $this->getJson('/api/v1/stock/discrepancies')->assertOk()->assertJsonPath('data.0.source', 'AGENT_RETURN');
    }

    public function test_a_difference_of_an_agent_without_an_account_is_recorded_without_a_flag(): void
    {
        $id = $this->approved([[$this->serum, 10]]);
        $line = AgentReturn::query()->findOrFail($id)->lines()->sole()->id;
        $this->agentUser->forceFill(['agent_id' => null])->save();

        $this->receiveIt($id, [['line_id' => $line, 'actual_quantity' => 8]])->assertOk();

        $this->assertNull(StockDiscrepancy::query()->sole()->flag_id);
        $this->assertSame(0, Flag::query()->count());
    }

    public function test_the_received_quantities_are_checked(): void
    {
        $id = $this->approved();
        $line = AgentReturn::query()->findOrFail($id)->lines->sole()->id;

        $this->receiveIt($id, [['line_id' => $line, 'actual_quantity' => 11]])->assertUnprocessable()->assertJsonValidationErrors(['lines.0.actual_quantity']);
        $this->receiveIt($id, [['line_id' => 999, 'actual_quantity' => 1]])->assertUnprocessable()->assertJsonValidationErrors(['lines.0.line_id']);
        $this->receiveIt($id, [['line_id' => $line, 'actual_quantity' => 1], ['line_id' => $line, 'actual_quantity' => 2]])
            ->assertUnprocessable()->assertJsonValidationErrors(['lines.0.line_id']);

        $this->assertSame([100, 10], $this->stockOf($this->store, $this->serum));
    }

    public function test_each_role_sees_its_own_part(): void
    {
        $pending = $this->asked([[$this->serum, 1]]);
        $moving = $this->approved([[$this->serum, 2]]);
        $others = AgentReturn::factory()->create(['created_at' => '2027-03-01 09:00:00']);
        $ids = fn (string $query = ''): array => array_column($this->getJson(self::URL.$query)->assertOk()->json('data'), 'id');

        $this->signIn($this->agentUser);
        $this->assertSame([$pending, $moving], $ids());
        $this->getJson(self::URL."/{$others->id}")->assertNotFound();

        $this->signIn($this->logistics);
        $this->assertSame([$moving], $ids());
        $this->getJson(self::URL."/{$moving}")->assertOk();
        $this->getJson(self::URL."/{$pending}")->assertNotFound();
        $this->receiveIt($pending)->assertNotFound();

        $this->signIn($this->sales);
        $this->assertSame([$pending, $others->id, $moving], $ids());
        $this->assertSame([$moving], $ids('?status=IN_TRANSIT'));
        $this->assertSame([$pending, $others->id, $moving], $ids('?status=PENDING&status=IN_TRANSIT'));
        $this->assertSame([$others->id], $ids("?agent_id={$others->agent_id}"));
        $this->assertSame([$others->id], $ids('?to=2027-03-02'));
    }

    public function test_the_list_asks_the_same_queries_however_long_it_is(): void
    {
        $count = function (): int {
            $this->signIn(User::query()->findOrFail($this->sales->id));
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::URL)->assertOk();

            return count(DB::getQueryLog());
        };

        $this->approved();
        // The first request also fills the cache of permissions.
        $count();
        $one = $count();
        $this->approved([[$this->cream, 1]]);
        $this->approved([[$this->serum, 1], [$this->cream, 1]]);

        $this->assertSame($one, $count());
    }

    public function test_the_other_screens_show_what_waits(): void
    {
        $pending = $this->asked();
        $moving = $this->approved([[$this->cream, 1]]);

        $this->signIn($this->sales);
        $this->getJson("/api/v1/agents/{$this->agent->id}/overview")->assertOk()->assertJsonPath('data.returns.agent_returns_pending', 1);

        $this->signIn(User::factory()->withRole(SystemRole::It)->create());
        $this->getJson("/api/v1/users/{$this->agentUser->id}/deactivation-preview")->assertOk()
            ->assertJsonPath('data.pending_documents', [
                ['type' => 'agent_return', 'id' => $pending, 'status' => 'PENDING'],
                ['type' => 'agent_return', 'id' => $moving, 'status' => 'IN_TRANSIT'],
            ])
            ->assertJsonPath('data.outcome', [
                ['what' => 'إرجاع للمستودع: '.sprintf('ART-%06d', $pending), 'goes_to' => 'يبقى بانتظار القرار'],
                ['what' => 'إرجاع للمستودع: '.sprintf('ART-%06d', $moving), 'goes_to' => 'يبقى بالطريق حتى يستلمه اللوجستي'],
            ]);
    }

    /**
     * Asks as the agent: ten of the serum unless told otherwise.
     *
     * @param  list<array{Batch, int}>  $lines
     * @param  array<string, mixed>  $changes
     * @param  array<string, string>  $headers
     * @return TestResponse<Response>
     */
    private function send(array $lines = [], array $changes = [], array $headers = []): TestResponse
    {
        $this->signIn($this->agentUser);

        return $this->postJson(self::URL, $this->input($lines, $changes), $headers);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return TestResponse<Response>
     */
    private function postAsManager(array $changes = []): TestResponse
    {
        return $this->postJson(self::URL, $this->input([], ['agent_id' => $this->agent->id, ...$changes]));
    }

    /**
     * @param  list<array{Batch, int}>  $lines
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function input(array $lines, array $changes): array
    {
        return [
            'reason_id' => $this->reason->id,
            'lines' => array_map(
                fn (array $line): array => ['item_id' => $line[0]->item_id, 'batch_id' => $line[0]->id, 'quantity' => $line[1]],
                $lines ?: [[$this->serum, 10]],
            ),
            ...$changes,
        ];
    }

    /**
     * @param  list<array{Batch, int}>  $lines
     */
    private function asked(array $lines = []): int
    {
        return $this->send($lines)->assertCreated()->json('data.id');
    }

    /**
     * @param  list<array{Batch, int}>  $lines
     */
    private function approved(array $lines = []): int
    {
        $id = $this->asked($lines);
        $this->decide($id, $this->sales, ['to_location_id' => $this->warehouse->id])->assertOk();

        return $id;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return TestResponse<Response>
     */
    private function decide(int $id, User $by, array $body = []): TestResponse
    {
        $this->signIn($by);

        return $this->postJson(self::URL."/{$id}/decision", ['decision' => 'APPROVED', ...$body]);
    }

    /**
     * @param  list<array{line_id: int, actual_quantity: int}>|null  $short
     * @return TestResponse<Response>
     */
    private function receiveIt(int $id, ?array $short = null): TestResponse
    {
        $this->signIn($this->logistics);

        return $this->postJson(self::URL."/{$id}/receive", $short === null ? [] : ['lines' => $short]);
    }

    /**
     * @return array{int, int} On hand and held.
     */
    private function stockOf(Location $place, Batch $batch): array
    {
        $balance = StockBalance::query()->where(['location_id' => $place->id, 'batch_id' => $batch->id])->firstOrFail();

        return [$balance->on_hand, $balance->held];
    }

    private function assertTold(User $user, NotificationType $type): void
    {
        Notification::assertSentTo($user, UserNotification::class, fn (UserNotification $notification): bool => $notification->type === $type);
    }
}
