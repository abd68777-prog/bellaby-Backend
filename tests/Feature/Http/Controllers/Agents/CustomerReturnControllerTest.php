<?php

namespace Tests\Feature\Http\Controllers\Agents;

use App\Enums\AuditAction;
use App\Enums\BatchStatus;
use App\Enums\ListKey;
use App\Enums\NotificationType;
use App\Enums\PendingDecisionKind;
use App\Enums\StockMovementKind;
use App\Enums\SystemRole;
use App\Enums\UploadPurpose;
use App\Enums\UserType;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\CustomerReturn;
use App\Models\DamageReport;
use App\Models\Delegation;
use App\Models\Delivery;
use App\Models\DeliveryLine;
use App\Models\ListEntry;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Upload;
use App\Models\User;
use App\Notifications\UserNotification;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

class CustomerReturnControllerTest extends DeliveryTestCase
{
    private const string RETURNS = '/api/v1/customer-returns';

    private User $sales;

    private User $executive;

    private ListEntry $reason;

    private int $delivery;

    private int $line;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sales = User::factory()->withRole(SystemRole::SalesManager)->create();
        $this->executive = User::factory()->withRole(SystemRole::Executive)->create();
        $this->reason = ListEntry::factory()->create(['list_key' => ListKey::ReturnReasons]);
        // 10 units at 12.50.
        $this->delivery = $this->deliver();
        $this->line = DeliveryLine::query()->where('delivery_id', $this->delivery)->sole()->id;
    }

    public function test_a_guest_receives_a_401(): void
    {
        Auth::forgetGuards();

        $this->getJson(self::RETURNS)->assertUnauthorized();
        $this->postJson(self::RETURNS)->assertUnauthorized();
        $this->getJson(self::RETURNS.'/1')->assertUnauthorized();
        $this->postJson(self::RETURNS.'/1/decision')->assertUnauthorized();
    }

    public function test_each_action_receives_a_403_without_its_permission(): void
    {
        $this->postJson(self::RETURNS.'/1/decision')->assertForbidden();

        $this->signIn($this->sales);
        $this->postJson(self::RETURNS)->assertForbidden();

        $this->signIn($this->logistics);
        $this->getJson(self::RETURNS)->assertForbidden();
    }

    public function test_an_agent_reports_a_return_with_a_201_and_nothing_moves_yet(): void
    {
        Notification::fake();
        $photo = Upload::factory()->create(['user_id' => $this->agentUser->id, 'purpose' => UploadPurpose::DamagePhoto]);

        $response = $this->report(4, ['note' => 'علبة مفتوحة', 'attachments' => [$photo->id]])
            ->assertCreated()
            ->assertJsonPath('data.status', 'PENDING')
            ->assertJsonPath('data.delivery_id', $this->delivery)
            ->assertJsonPath('data.customer.name', 'صيدلية الأمل')
            ->assertJsonPath('data.reason.id', $this->reason->id)
            ->assertJsonPath('data.delivery_line.returned_pending', 4)
            ->assertJsonPath('data.delivery_line.returnable_quantity', 6)
            ->assertJsonPath('data.attachments.0.upload_id', $photo->id);

        $id = $response->json('data.id');
        $response->assertJsonPath('data.reference', sprintf('CRT-%06d', $id));
        $this->assertSame(90, $this->inStore($this->serum));
        $this->assertSame('125.00', Delivery::query()->findOrFail($this->delivery)->estimated_value);
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::CustomerReturnCreate->value, 'entity_id' => $id]);
        Notification::assertSentTo($this->sales, UserNotification::class, fn (UserNotification $notification): bool => $notification->type === NotificationType::ReturnReported);

        $this->signIn($this->sales);
        $this->getJson('/api/v1/me/pending-decisions')->assertJsonPath('data.0.kind', PendingDecisionKind::CustomerReturn->value)->assertJsonPath('data.0.ref_id', $id);
    }

    public function test_the_input_is_checked(): void
    {
        $this->withoutContractCheck()->postJson(self::RETURNS)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['delivery_line_id', 'quantity', 'reason_id']);

        $others = DeliveryLine::factory()->create();
        $this->report(1, ['delivery_line_id' => $others->id])->assertUnprocessable()->assertJsonValidationErrors(['delivery_line_id']);

        $recall = ListEntry::query()->where(['list_key' => ListKey::ReturnReasons, 'system_key' => 'BATCH_RECALL'])->sole();
        $damage = ListEntry::factory()->create(['list_key' => ListKey::DamageReasons]);
        $photo = Upload::factory()->create(['user_id' => $this->agentUser->id, 'purpose' => UploadPurpose::DamagePhoto]);

        foreach ([$recall->id, $damage->id] as $reason) {
            $this->report(1, ['reason_id' => $reason])->assertUnprocessable()->assertJsonValidationErrors(['reason_id']);
        }

        $this->report(1, ['attachments' => [$photo->id]])->assertCreated();
        $this->report(1, ['attachments' => [$photo->id]])->assertUnprocessable()->assertJsonValidationErrors(['attachments.0']);

        $photos = Upload::factory()->count(4)->create(['user_id' => $this->agentUser->id, 'purpose' => UploadPurpose::DamagePhoto]);
        $this->report(1, ['attachments' => $photos->modelKeys()])->assertUnprocessable()->assertJsonValidationErrors(['attachments']);

        $damaged = DamageReport::factory()->create();
        $damaged->attachments()->attach($photos[0]->id);
        $this->report(1, ['attachments' => [$photos[0]->id]])->assertUnprocessable()->assertJsonValidationErrors(['attachments.0']);
    }

    public function test_no_more_than_what_is_left_of_the_line_is_returned(): void
    {
        $this->report(6)->assertCreated();

        $this->report(5)->assertUnprocessable()
            ->assertJsonPath('code', 'return_exceeds_delivered')
            ->assertJsonValidationErrors(['quantity']);
        $this->report(4)->assertCreated();
        $this->report(1)->assertUnprocessable();

        $this->assertDatabaseCount('customer_returns', 2);
    }

    public function test_a_suspended_batch_comes_back_because_of_the_recall(): void
    {
        $this->serum->forceFill(['status' => BatchStatus::Suspended])->save();

        $this->report(2)->assertCreated()->assertJsonPath('data.reason.system_key', 'BATCH_RECALL');
    }

    public function test_the_same_idempotency_key_reports_once(): void
    {
        $headers = ['Idempotency-Key' => (string) Str::uuid()];

        $this->report(2, headers: $headers)->assertCreated();
        $this->report(2, headers: $headers)->assertCreated();

        $this->assertDatabaseCount('customer_returns', 1);
    }

    public function test_a_delivery_that_is_cancelled_written_off_or_waiting_takes_no_return(): void
    {
        $this->ask($this->delivery)->assertOk();

        $this->withoutContractCheck()->report(1)->assertConflict()->assertJsonPath('code', 'invalid_status');

        $this->decide($this->delivery, $this->executive)->assertOk();
        $this->withoutContractCheck()->report(1)->assertConflict()->assertJsonPath('current_status', 'CANCELLED');
    }

    public function test_a_paid_delivery_still_takes_a_return(): void
    {
        $this->signIn($this->agentUser);
        $this->postJson(self::URL."/{$this->delivery}/collect")->assertOk();

        $this->report(1)->assertCreated();
    }

    public function test_a_restocked_return_goes_back_to_the_agent_and_is_no_longer_owed(): void
    {
        Notification::fake();
        $id = $this->report(4)->json('data.id');

        $this->judge($id, $this->sales, ['decision' => 'RESTOCKED'])
            ->assertOk()
            ->assertJsonPath('data.status', 'RESTOCKED')
            ->assertJsonPath('data.responsibility', null)
            ->assertJsonPath('data.decided_by.id', $this->sales->id)
            ->assertJsonPath('data.delivery_line.returned_accepted', 4)
            ->assertJsonPath('data.delivery_line.returned_pending', 0)
            ->assertJsonPath('data.delivery_line.returnable_quantity', 6);

        $this->assertSame(94, $this->inStore($this->serum));
        $this->assertSame(1, StockMovement::query()->where('kind', StockMovementKind::CustomerReturn)->count());
        $this->getJson(self::URL."/{$this->delivery}")->assertJsonPath('data.estimated_value', '75.00');
        $this->getJson('/api/v1/receivables')->assertJsonPath('totals.due_value', '75.00');
        Notification::assertSentTo($this->agentUser, UserNotification::class, fn (UserNotification $notification): bool => $notification->type === NotificationType::ReturnDecided && $notification->refId === $id);

        $this->judge($id, $this->executive, ['decision' => 'REJECTED', 'reason' => 'x'])
            ->assertConflict()
            ->assertJsonPath('code', 'already_decided')
            ->assertJsonPath('decided_by.id', $this->sales->id);
    }

    public function test_a_damaged_return_is_not_owed_and_moves_no_stock(): void
    {
        $id = $this->report(4)->json('data.id');

        $this->withoutContractCheck()->judge($id, $this->sales, ['decision' => 'DAMAGED'])->assertUnprocessable()->assertJsonValidationErrors(['responsibility']);
        $this->judge($id, $this->sales, ['decision' => 'DAMAGED', 'responsibility' => 'AGENT'])
            ->assertOk()->assertJsonPath('data.responsibility', 'AGENT');

        $this->assertSame(90, $this->inStore($this->serum));
        $this->assertSame('75.00', Delivery::query()->findOrFail($this->delivery)->estimated_value);
    }

    public function test_a_rejected_return_changes_nothing_and_needs_a_reason(): void
    {
        $id = $this->report(4)->json('data.id');

        $this->withoutContractCheck()->judge($id, $this->sales, ['decision' => 'REJECTED'])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $this->judge($id, $this->sales, ['decision' => 'REJECTED', 'reason' => 'ليست من بضاعتنا'])
            ->assertOk()
            ->assertJsonPath('data.decision_reason', 'ليست من بضاعتنا')
            ->assertJsonPath('data.delivery_line.returnable_quantity', 10);

        $this->assertSame('125.00', Delivery::query()->findOrFail($this->delivery)->estimated_value);
    }

    public function test_a_delegate_decides_on_behalf_of_another(): void
    {
        $id = $this->report(1)->json('data.id');
        $delegate = User::factory()->withRole(SystemRole::Accounting)->create();
        Delegation::factory()->create(['delegator_id' => $this->executive->id, 'delegate_id' => $delegate->id, 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-31']);

        $this->judge($id, $delegate, ['decision' => 'RESTOCKED'])->assertOk()->assertJsonPath('data.on_behalf_of.id', $this->executive->id);
    }

    public function test_a_delegate_neither_sees_nor_decides_on_their_own_return(): void
    {
        $id = $this->report(1)->json('data.id');
        Delegation::factory()->create(['delegator_id' => $this->executive->id, 'delegate_id' => $this->agentUser->id, 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-31']);

        $this->judge($id, $this->agentUser, ['decision' => 'RESTOCKED'])->assertForbidden()->assertJsonPath('code', 'self_decision_forbidden');
        // No system role that reports returns has the inbox.
        $this->agentUser->givePermissionTo('pending_decisions.view');
        $this->signIn($this->agentUser);
        $this->getJson('/api/v1/me/pending-decisions')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_the_inbox_shows_only_what_is_within_the_viewers_governorates(): void
    {
        $inside = $this->report(1)->json('data.id');
        CustomerReturn::factory()->create();
        $this->ask($this->deliver([[$this->cream, 1]]))->assertOk();
        $outside = Delivery::factory()->create();
        $outside->forceFill(['status' => 'APPROVAL_PENDING', 'request_type' => 'CANCEL', 'requested_at' => now(), 'requested_by' => $outside->created_by])->save();

        $role = Role::create(['name' => 'coordinator', 'label' => 'Coordinator', 'platform' => UserType::Web]);
        $role->givePermissionTo('returns.decide', 'deliveries.approve', 'pending_decisions.view');
        $local = User::factory()->create();
        $local->syncRoles($role);
        $local->governorates()->attach($this->customer->governorate_id);
        $this->signIn($local);

        $rows = $this->getJson('/api/v1/me/pending-decisions')->assertOk()->assertJsonCount(2, 'data')->json('data');

        $this->assertEqualsCanonicalizing(['CUSTOMER_RETURN', 'DELIVERY_CANCEL'], array_column($rows, 'kind'));
        $this->assertContains($inside, array_column($rows, 'ref_id'));
    }

    public function test_a_delivery_with_a_return_is_not_cancelled(): void
    {
        $id = $this->report(2)->json('data.id');

        // Neither request while it waits.
        $this->ask($this->delivery)->assertUnprocessable()->assertJsonValidationErrors(['type']);
        $this->ask($this->delivery, 'WRITE_OFF')->assertUnprocessable()->assertJsonValidationErrors(['type']);

        $this->judge($id, $this->sales, ['decision' => 'RESTOCKED'])->assertOk();

        // Its units are back already: only the write-off remains.
        $this->ask($this->delivery)->assertUnprocessable()->assertJsonValidationErrors(['type']);
        $this->ask($this->delivery, 'WRITE_OFF')->assertOk();
        $this->assertSame(92, $this->inStore($this->serum));
    }

    public function test_a_rejected_return_does_not_stop_a_cancellation(): void
    {
        $id = $this->report(2)->json('data.id');
        $this->judge($id, $this->sales, ['decision' => 'REJECTED', 'reason' => 'x'])->assertOk();

        $this->ask($this->delivery)->assertOk();
        $this->decide($this->delivery, $this->executive)->assertOk();

        $this->assertSame(100, $this->inStore($this->serum));
    }

    public function test_an_agent_sees_only_its_own_returns_and_the_list_is_filtered(): void
    {
        $mine = $this->report(1)->json('data.id');
        $decided = $this->report(1)->json('data.id');
        $this->judge($decided, $this->sales, ['decision' => 'RESTOCKED'])->assertOk();
        $other = CustomerReturn::factory()->create(['created_at' => '2027-03-01 09:00:00']);

        $ids = fn (string $query): array => array_column($this->getJson(self::RETURNS.$query)->assertOk()->json('data'), 'id');

        $this->assertSame([$other->id, $mine, $decided], $ids(''));
        $this->assertSame([$decided], $ids('?status=RESTOCKED'));
        $this->assertSame([$other->id], $ids('?to=2027-03-02'));
        $this->assertSame([$mine, $decided], $ids("?customer_id={$this->customer->id}"));
        $this->assertSame([$mine, $decided], $ids("?agent_id={$this->agentUser->agent_id}"));

        $this->signIn($this->agentUser);
        $this->assertSame([$mine, $decided], $ids(''));
        $this->getJson(self::RETURNS."/{$other->id}")->assertNotFound();
    }

    public function test_one_return_is_read_by_its_agent_and_by_who_decides(): void
    {
        $id = $this->report(2)->json('data.id');

        foreach ([$this->agentUser, $this->sales] as $reader) {
            $this->signIn($reader);
            $this->getJson(self::RETURNS."/{$id}")->assertOk()
                ->assertJsonPath('data.id', $id)
                ->assertJsonPath('data.delivery_line.returned_pending', 2);
        }
    }

    public function test_the_list_asks_the_same_queries_however_long_it_is(): void
    {
        $count = function (): int {
            $this->signIn(User::query()->findOrFail($this->sales->id));
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::RETURNS)->assertOk();

            return count(DB::getQueryLog());
        };

        $this->report(1)->assertCreated();
        // The first request also fills the cache of permissions.
        $count();
        $one = $count();
        $this->report(1)->assertCreated();
        $this->report(1)->assertCreated();

        $this->assertSame($one, $count());
    }

    public function test_the_other_screens_show_the_returns(): void
    {
        $id = $this->report(3)->assertCreated()->json('data.id');
        $agent = Agent::query()->findOrFail($this->agentUser->agent_id);

        $this->signIn($this->sales);
        $this->getJson("/api/v1/agents/{$agent->id}/overview")->assertOk()->assertJsonPath('data.returns.customer_returns_pending', 1);

        $this->signIn($this->executive);
        $this->getJson("/api/v1/batches/{$this->serum->id}/recall-trace")->assertOk()
            ->assertJsonPath('data.customer_returns.0.customer_name', 'صيدلية الأمل')
            ->assertJsonPath('data.customer_returns.0.quantity', 3)
            ->assertJsonPath('data.customer_returns.0.status', 'PENDING');

        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::CustomerReturnCreate)->count());

        $this->signIn(User::factory()->withRole(SystemRole::It)->create());
        $this->getJson("/api/v1/users/{$this->agentUser->id}/deactivation-preview")->assertOk()
            ->assertJsonPath('data.outcome', [['what' => 'مرتجع صيدلية: '.sprintf('CRT-%06d', $id), 'goes_to' => 'يبقى بانتظار القرار']]);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @param  array<string, string>  $headers
     * @return TestResponse<Response>
     */
    private function report(int $quantity, array $changes = [], array $headers = []): TestResponse
    {
        $this->signIn($this->agentUser);

        return $this->postJson(self::RETURNS, ['delivery_line_id' => $this->line, 'quantity' => $quantity, 'reason_id' => $this->reason->id, ...$changes], $headers);
    }

    /**
     * @param  array<string, string>  $body
     * @return TestResponse<Response>
     */
    private function judge(int $id, User $by, array $body): TestResponse
    {
        $this->signIn($by);

        return $this->postJson(self::RETURNS."/{$id}/decision", $body);
    }
}
