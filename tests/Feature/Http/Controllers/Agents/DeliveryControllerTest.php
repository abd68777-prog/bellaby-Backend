<?php

namespace Tests\Feature\Http\Controllers\Agents;

use App\Enums\AuditAction;
use App\Enums\AuditEntity;
use App\Enums\BatchStatus;
use App\Enums\DeliveryStatus;
use App\Enums\DisputeStatus;
use App\Enums\NotificationType;
use App\Enums\PendingDecisionKind;
use App\Enums\StockMovementKind;
use App\Enums\SystemRole;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Delegation;
use App\Models\Delivery;
use App\Models\Dispute;
use App\Models\ItemPrice;
use App\Models\StockMovement;
use App\Models\User;
use App\Notifications\UserNotification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class DeliveryControllerTest extends DeliveryTestCase
{
    private User $executive;

    private User $sales;

    protected function setUp(): void
    {
        parent::setUp();

        $this->executive = User::factory()->withRole(SystemRole::Executive)->create();
        $this->sales = User::factory()->withRole(SystemRole::SalesManager)->create();
    }

    public function test_a_guest_receives_a_401(): void
    {
        Auth::forgetGuards();

        $this->getJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL.'/preview')->assertUnauthorized();
        $this->getJson(self::URL.'/1')->assertUnauthorized();

        foreach (['collect', 'request-approval', 'decision', 'refer-dispute'] as $action) {
            $this->postJson(self::URL."/1/{$action}")->assertUnauthorized();
        }
    }

    public function test_each_action_receives_a_403_without_its_permission(): void
    {
        $this->postJson(self::URL.'/1/decision')->assertForbidden();
        $this->postJson(self::URL.'/1/refer-dispute')->assertForbidden();

        $this->signIn($this->sales);

        foreach (['', '/preview', '/1/collect', '/1/request-approval', '/1/decision'] as $path) {
            $this->postJson(self::URL.$path)->assertForbidden();
        }

        $this->signIn($this->logistics);
        $this->getJson(self::URL)->assertForbidden();
    }

    public function test_an_agent_delivers_at_the_prices_of_today_with_a_201(): void
    {
        ItemPrice::factory()->create(['item_id' => $this->serum->item_id, 'amount' => '99.00', 'starts_on' => '2027-03-11']);

        $response = $this->postJson(self::URL, $this->input([[$this->serum, 10], [$this->cream, 3]], ['note' => 'دفعة أولى']))
            ->assertCreated()
            ->assertJsonPath('data.status', 'UNPAID')
            ->assertJsonPath('data.customer.name', 'صيدلية الأمل')
            ->assertJsonPath('data.expected_payment_date', '2027-03-20')
            ->assertJsonPath('data.lines.0.unit_price', '12.50')
            ->assertJsonPath('data.lines.0.line_value', '125.00')
            ->assertJsonPath('data.lines.0.returnable_quantity', 10)
            ->assertJsonPath('data.estimated_value', '137.00')
            ->assertJsonPath('data.days_overdue', 0)
            ->assertJsonPath('data.paid_on_time', null)
            ->assertJsonPath('data.pending_request', null)
            ->assertJsonPath('data.decision', null)
            ->assertJsonPath('data.dispute_id', null);

        $id = $response->json('data.id');
        $response->assertJsonPath('data.reference', sprintf('DLV-%06d', $id));
        $this->assertSame([90, 47], [$this->inStore($this->serum), $this->inStore($this->cream)]);
        $this->assertSame(2, StockMovement::query()->where('kind', StockMovementKind::Delivery)->where('ref_id', $id)->count());
        $this->assertSame('2027-03-10 09:00:00', $this->customer->refresh()->first_delivery_at?->toDateTimeString());
        $audit = AuditLog::query()->where('action', AuditAction::DeliveryCreate)->sole();
        $this->assertSame($id, (int) $audit->entity_id);
        // Monitoring reads the log and may not learn a price from it.
        $this->assertArrayNotHasKey('estimated_value', $audit->after);
    }

    public function test_the_same_idempotency_key_delivers_once(): void
    {
        $headers = ['Idempotency-Key' => (string) Str::uuid()];

        $first = $this->postJson(self::URL, $this->input(), $headers)->assertCreated();
        $second = $this->postJson(self::URL, $this->input(), $headers)->assertCreated();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(90, $this->inStore($this->serum));
    }

    public function test_the_input_is_checked(): void
    {
        $this->postJson(self::URL)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_id', 'expected_payment_date', 'lines']);

        $other = Customer::factory()->create();
        $this->postJson(self::URL, $this->input(changes: ['customer_id' => $other->id, 'expected_payment_date' => '2027-03-09']))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonValidationErrors(['customer_id', 'expected_payment_date']);

        $unpriced = $this->batch('gel');
        $this->receive($unpriced, $this->store, 5);
        $this->postJson(self::URL, $this->input([[$unpriced, 1]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines.0.item_id']);

        $this->assertDatabaseCount('deliveries', 0);
    }

    public function test_each_broken_business_rule_has_its_code_and_nothing_moves(): void
    {
        $refused = fn (array $input, string $code, string $field) => $this->postJson(self::URL, $input)
            ->assertUnprocessable()
            ->assertJsonPath('code', $code)
            ->assertJsonValidationErrors([$field]);

        $this->postJson(self::URL, $this->input(changes: ['expected_payment_date' => '2027-04-09']))->assertCreated();
        $refused($this->input(changes: ['expected_payment_date' => '2027-04-10']), 'payment_term_exceeded', 'expected_payment_date');
        $refused($this->input([[$this->serum, 91]]), 'insufficient_stock', 'lines.0.quantity');

        $this->serum->forceFill(['status' => BatchStatus::Suspended])->save();
        $refused($this->input(), 'batch_suspended', 'lines.0.batch_id');

        $expired = $this->batch('old', '2027-03-09');
        $this->receive($expired, $this->store, 5);
        ItemPrice::factory()->create(['item_id' => $expired->item_id, 'starts_on' => '2027-01-01']);
        $refused($this->input([[$expired, 1]]), 'batch_expired', 'lines.0.batch_id');

        $sample = $this->sample('tester');
        $refused($this->input([[$sample, 1]]), 'item_type_not_allowed_here', 'lines.0.item_id');

        $this->assertDatabaseCount('deliveries', 1);
    }

    public function test_a_preview_prices_the_lines_and_saves_nothing(): void
    {
        $this->postJson(self::URL.'/preview', $this->input([[$this->serum, 10]]))
            ->assertOk()
            ->assertJsonPath('data.lines.0.unit_price', '12.50')
            ->assertJsonPath('data.lines.0.line_value', '125.00')
            ->assertJsonPath('data.lines.0.available', 100)
            ->assertJsonPath('data.estimated_value', '125.00');

        $this->postJson(self::URL.'/preview', $this->input([[$this->serum, 101]]))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'insufficient_stock');

        $this->assertDatabaseCount('deliveries', 0);
        $this->assertSame(100, $this->inStore($this->serum));
    }

    public function test_the_agent_collects_an_unpaid_delivery_once(): void
    {
        $id = $this->deliver();
        $this->travelTo('2027-03-20 20:00:00');

        $this->postJson(self::URL."/{$id}/collect")->assertOk()
            ->assertJsonPath('data.status', 'PAID')
            ->assertJsonPath('data.collected_at', '2027-03-20T20:00:00Z')
            ->assertJsonPath('data.paid_on_time', true);

        $this->postJson(self::URL."/{$id}/collect")->assertConflict()
            ->assertJsonPath('code', 'invalid_status')
            ->assertJsonPath('current_status', 'PAID');
        $this->ask($id)->assertConflict();
        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::DeliveryCollect)->count());
    }

    public function test_a_payment_after_midnight_in_damascus_is_late(): void
    {
        $id = $this->deliver();
        // 00:30 on the 21st there.
        $this->travelTo('2027-03-20 21:30:00');

        $this->postJson(self::URL."/{$id}/collect")->assertOk()->assertJsonPath('data.paid_on_time', false);
    }

    public function test_a_request_tells_the_approvers_and_waits_in_their_inbox(): void
    {
        Notification::fake();
        $id = $this->deliver();

        $this->ask($id)->assertOk()
            ->assertJsonPath('data.status', 'APPROVAL_PENDING')
            ->assertJsonPath('data.pending_request.type', 'CANCEL')
            ->assertJsonPath('data.pending_request.reason', 'لم تُسلَّم');

        Notification::assertSentTo($this->executive, UserNotification::class, fn (UserNotification $notification): bool => $notification->type === NotificationType::DeliveryApprovalRequested);
        $this->ask($id)->assertConflict();

        $this->signIn($this->executive);
        $this->getJson('/api/v1/me/pending-decisions')->assertOk()
            ->assertJsonPath('data.0.kind', PendingDecisionKind::DeliveryCancel->value)
            ->assertJsonPath('data.0.ref_id', $id);
    }

    public function test_the_request_needs_a_type_and_a_reason(): void
    {
        $id = $this->deliver();

        $this->postJson(self::URL."/{$id}/request-approval", ['type' => 'REFUND'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type', 'reason']);
    }

    public function test_an_approved_cancellation_puts_the_units_back(): void
    {
        Notification::fake();
        $kept = $this->deliver([[$this->cream, 1]]);
        $this->travelTo('2027-03-11 09:00:00');
        $id = $this->deliver([[$this->serum, 10], [$this->cream, 2]]);
        $this->ask($id)->assertOk();

        $this->decide($id, $this->executive)->assertOk()
            ->assertJsonPath('data.status', 'CANCELLED')
            ->assertJsonPath('data.decision.type', 'CANCEL')
            ->assertJsonPath('data.decision.outcome', 'APPROVED')
            ->assertJsonPath('data.decision.decided_by.id', $this->executive->id)
            ->assertJsonPath('data.decision.on_behalf_of', null)
            ->assertJsonPath('data.pending_request', null);

        $this->assertSame([100, 49], [$this->inStore($this->serum), $this->inStore($this->cream)]);
        $this->assertSame(2, StockMovement::query()->where('kind', StockMovementKind::Reversal)->where('ref_id', $id)->count());
        // The cancelled one is no longer the customer's last delivery.
        $this->assertSame(Delivery::query()->findOrFail($kept)->delivered_at->toDateTimeString(), $this->customer->refresh()->last_delivery_at?->toDateTimeString());
        Notification::assertSentTo($this->agentUser, UserNotification::class, fn (UserNotification $notification): bool => $notification->type === NotificationType::DeliveryApprovalDecided);

        $this->decide($id, $this->executive)->assertConflict()
            ->assertJsonPath('code', 'already_decided')
            ->assertJsonPath('decided_by.id', $this->executive->id);
    }

    public function test_an_approved_write_off_moves_no_stock(): void
    {
        $id = $this->deliver();
        $this->ask($id, 'WRITE_OFF')->assertOk();

        $this->decide($id, $this->executive)->assertOk()->assertJsonPath('data.status', 'WRITTEN_OFF');

        $this->assertSame(90, $this->inStore($this->serum));
    }

    public function test_a_refused_request_leaves_it_owed_and_it_may_be_asked_again(): void
    {
        $id = $this->deliver();
        $this->ask($id)->assertOk();

        $this->decide($id, $this->executive, 'REJECTED')->assertOk()
            ->assertJsonPath('data.status', 'UNPAID')
            ->assertJsonPath('data.decision.outcome', 'REJECTED');

        // Under the names the contract gives them.
        $audit = AuditLog::query()->where('entity_type', AuditEntity::Delivery)->latest('id')->firstOrFail();
        $this->assertSame('CANCEL', $audit->before['pending_request']['type']);
        $this->assertNull($audit->before['decision']);
        $this->assertNull($audit->after['pending_request']);
        $this->assertSame('REJECTED', $audit->after['decision']['outcome']);

        $this->ask($id, 'WRITE_OFF')->assertOk()->assertJsonPath('data.decision', null);
        $this->assertSame(90, $this->inStore($this->serum));
    }

    public function test_the_account_that_asked_is_the_one_shown_and_told(): void
    {
        Notification::fake();
        $colleague = User::factory()->withRole(SystemRole::Agent)->create(['agent_id' => $this->agentUser->agent_id]);
        $id = $this->deliver();
        $this->signIn($colleague);
        $this->postJson(self::URL."/{$id}/request-approval", ['type' => 'CANCEL', 'reason' => 'خطأ'])->assertOk();

        $this->signIn($this->executive);
        $this->getJson('/api/v1/me/pending-decisions')->assertJsonPath('data.0.requested_by.id', $colleague->id);
        $this->decide($id, $this->executive)->assertOk();

        Notification::assertSentTo($colleague, UserNotification::class, fn (UserNotification $notification): bool => $notification->type === NotificationType::DeliveryApprovalDecided);
        Notification::assertNotSentTo($this->agentUser, UserNotification::class);
    }

    public function test_a_refused_request_then_a_collection_names_the_collection(): void
    {
        $id = $this->deliver();
        $this->ask($id)->assertOk();
        $this->decide($id, $this->executive, 'REJECTED')->assertOk();
        $this->signIn($this->agentUser);
        $this->travelTo('2027-03-12 09:00:00');
        $this->postJson(self::URL."/{$id}/collect")->assertOk();

        $this->postJson(self::URL."/{$id}/collect")->assertConflict()
            ->assertJsonPath('changed_by', null)
            ->assertJsonPath('changed_at', '2027-03-12T09:00:00.000000Z');
    }

    public function test_a_closed_dispute_lets_it_stall_and_be_referred_again(): void
    {
        $id = $this->deliver();
        Dispute::factory()->create(['delivery_id' => $id, 'status' => DisputeStatus::Closed]);
        $this->travelTo('2027-05-01 09:00:00');
        $this->signIn($this->sales);

        $this->getJson(self::URL."/{$id}")->assertJsonPath('data.is_stalled', true);
        $this->postJson(self::URL."/{$id}/refer-dispute")->assertOk();
        $this->getJson(self::URL."/{$id}")->assertJsonPath('data.is_stalled', false);
    }

    public function test_there_is_nothing_to_decide_on_an_unpaid_delivery(): void
    {
        $id = $this->deliver();

        $this->decide($id, $this->executive)->assertConflict()->assertJsonPath('code', 'invalid_status')->assertJsonPath('current_status', 'UNPAID');
    }

    public function test_a_delegate_decides_on_behalf_of_the_executive(): void
    {
        $id = $this->deliver();
        $this->ask($id)->assertOk();
        Delegation::factory()->create(['delegator_id' => $this->executive->id, 'delegate_id' => $this->sales->id, 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-31']);

        $this->decide($id, $this->sales)->assertOk()->assertJsonPath('data.decision.on_behalf_of.id', $this->executive->id);
    }

    public function test_a_debt_is_referred_once_and_is_still_collected(): void
    {
        Notification::fake();
        $legal = User::factory()->withRole(SystemRole::Legal)->create();
        $id = $this->deliver();
        $this->travelTo('2027-05-01 09:00:00');

        $this->getJson(self::URL."/{$id}")->assertJsonPath('data.days_overdue', 42)->assertJsonPath('data.is_stalled', true);

        $this->signIn($this->sales);
        $dispute = $this->postJson(self::URL."/{$id}/refer-dispute", ['note' => 'لا يرد'])->assertOk()->json('data.dispute_id');

        $this->postJson(self::URL."/{$id}/refer-dispute")->assertConflict()->assertJsonPath('code', 'already_referred');
        $this->assertSame(['لا يرد', DisputeStatus::Stage1], [Dispute::query()->findOrFail($dispute)->description, Dispute::query()->findOrFail($dispute)->status]);
        Notification::assertSentTo($legal, UserNotification::class, fn (UserNotification $notification): bool => $notification->type === NotificationType::DisputeReferred);
        $this->getJson(self::URL."/{$id}")->assertJsonPath('data.dispute.id', $dispute)->assertJsonPath('data.is_stalled', false);

        $this->signIn($this->agentUser);
        $this->getJson(self::URL."/{$id}")->assertJsonPath('data.dispute_id', $dispute)->assertJsonPath('data.dispute', null);
        $this->postJson(self::URL."/{$id}/collect")->assertOk();
    }

    public function test_only_an_unpaid_delivery_is_referred(): void
    {
        $id = $this->deliver();
        $this->postJson(self::URL."/{$id}/collect")->assertOk();
        $this->signIn($this->sales);

        $this->postJson(self::URL."/{$id}/refer-dispute")->assertConflict()->assertJsonPath('code', 'invalid_status');
        $this->assertDatabaseCount('disputes', 0);
    }

    public function test_an_agent_sees_only_its_own_deliveries(): void
    {
        $mine = $this->deliver();
        $other = Delivery::factory()->create();

        $this->getJson(self::URL)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine);
        $this->getJson(self::URL."/{$other->id}")->assertNotFound();
        $this->postJson(self::URL."/{$other->id}/collect")->assertNotFound();
        $this->postJson(self::URL."/{$other->id}/request-approval", ['type' => 'CANCEL', 'reason' => 'x'])->assertNotFound();

        $this->signIn($this->sales);
        $this->getJson(self::URL)->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_the_list_is_searched_filtered_and_sorted(): void
    {
        $agent = $this->agentUser->agent_id;
        $make = fn (array $attributes): int => Delivery::factory()->create(['customer_id' => $this->customer->id, 'agent_id' => $agent, ...$attributes])->id;
        $late = $make(['delivered_at' => '2027-02-01 09:00:00', 'expected_payment_date' => '2027-03-01']);
        $soon = $make(['delivered_at' => '2027-03-05 09:00:00', 'expected_payment_date' => '2027-03-12']);
        $paid = $make(['delivered_at' => '2027-03-08 09:00:00', 'expected_payment_date' => '2027-03-02', 'status' => DeliveryStatus::Paid]);
        $far = Delivery::factory()->create(['delivered_at' => '2027-03-09 09:00:00', 'expected_payment_date' => '2027-04-01']);
        $this->signIn($this->sales);

        $ids = fn (string $query): array => array_column($this->getJson(self::URL.$query)->assertOk()->json('data'), 'id');

        $this->assertSame([$far->id, $paid, $soon, $late], $ids(''));
        $this->assertSame([$late, $soon, $far->id, $paid], $ids('?sort=overdue_first'));
        $this->assertSame([$late, $paid, $soon, $far->id], $ids('?sort=expected_payment_date'));
        $this->assertSame([$late], $ids('?payment_overdue=true'));
        $this->assertSame([$far->id, $paid, $soon], $ids('?payment_overdue=false'));
        $this->assertSame([$soon], $ids('?due_within_days=3'));
        $this->assertSame([$paid], $ids('?status=PAID'));
        $this->assertSame([$far->id], $ids("?agent_id={$far->agent_id}"));
        $this->assertSame([$paid, $soon, $late], $ids("?customer_id={$this->customer->id}"));
        $this->assertSame([$late], $ids('?to=2027-02-28'));
        $this->assertSame([$paid, $soon, $late], $ids('?q=الأمل'));
        $this->assertSame([$soon], $ids('?q='.sprintf('DLV-%06d', $soon)));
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

        $this->deliver();
        // The first request also fills the cache of permissions.
        $count();
        $one = $count();
        $this->deliver([[$this->cream, 1]]);
        $this->deliver([[$this->serum, 1], [$this->cream, 1]]);

        $this->assertSame($one, $count());
    }

    public function test_the_other_screens_show_what_was_delivered(): void
    {
        $id = $this->deliver();
        $cancelled = $this->deliver([[$this->serum, 2]]);
        $this->ask($cancelled)->assertOk();
        $this->decide($cancelled, $this->executive)->assertOk();
        $agent = Agent::query()->findOrFail($this->agentUser->agent_id);
        $this->travelTo('2027-03-25 09:00:00');

        $this->signIn($this->sales);
        $this->getJson("/api/v1/agents/{$agent->id}")
            ->assertJsonPath('data.unpaid_value', '125.00')
            ->assertJsonPath('data.overdue_value', '125.00')
            ->assertJsonPath('data.sales_value_month', '125.00');
        $this->getJson("/api/v1/agents/{$agent->id}/overview")->assertOk()
            ->assertJsonPath('data.deliveries.month_count', 1)
            ->assertJsonPath('data.deliveries.latest.1.id', $id)
            ->assertJsonPath('data.receivables.due_value', '125.00')
            ->assertJsonPath('data.receivables.overdue_value', '125.00');
        $this->getJson("/api/v1/customers/{$this->customer->id}")->assertJsonPath('data.unpaid_value', '125.00');

        $this->signIn($this->executive);
        $this->getJson("/api/v1/batches/{$this->serum->id}/recall-trace")->assertOk()
            ->assertJsonCount(1, 'data.customer_deliveries')
            ->assertJsonPath('data.customer_deliveries.0.customer_name', 'صيدلية الأمل')
            ->assertJsonPath('data.customer_deliveries.0.quantity', 10);
    }
}
