<?php

namespace Tests\Feature\Http\Controllers\Transfers;

use App\Actions\SaveTransfer;
use App\Enums\AuditAction;
use App\Enums\BatchStatus;
use App\Enums\ErrorCode;
use App\Enums\NotificationType;
use App\Enums\StockMovementKind;
use App\Enums\SystemRole;
use App\Exceptions\ApiException;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockHold;
use App\Models\StockMovement;
use App\Models\Transfer;
use App\Models\User;
use App\Notifications\UserNotification;
use App\Support\Stock\Balances;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Http\Controllers\Stock\StockTestCase;

class TransferControllerTest extends StockTestCase
{
    private const string URL = '/api/v1/transfers';

    private Batch $milk;

    private Batch $gift;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->milk = $this->batch('milk');
        $this->gift = $this->sample('gift');
        $this->receive($this->milk, $this->warehouse, 10);
        $this->receive($this->gift, $this->warehouse, 10);
    }

    public function test_a_guest_receives_a_401(): void
    {
        Auth::forgetGuards();

        $this->getJson(self::URL)->assertUnauthorized();
        $this->getJson(self::URL.'/1')->assertUnauthorized();
        $this->postJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL.'/1/receive')->assertUnauthorized();
        $this->postJson(self::URL.'/1/cancel')->assertUnauthorized();
    }

    public function test_each_operation_without_its_permission_receives_a_403(): void
    {
        $this->postJson(self::URL.'/1/receive')->assertForbidden();

        $this->signIn($this->agentUser);
        $this->postJson(self::URL)->assertForbidden();
        $this->postJson(self::URL.'/1/cancel')->assertForbidden();

        $this->signIn(User::factory()->withRole(SystemRole::Supervisor)->create());
        $this->getJson(self::URL)->assertForbidden();
        $this->getJson(self::URL.'/1')->assertForbidden();
    }

    public function test_stock_is_sent_with_a_201_and_held_until_it_arrives(): void
    {
        $this->send($this->store, [$this->line($this->milk, 4)], ['note' => 'شحنة'])
            ->assertCreated()
            ->assertJsonPath('data.reference', sprintf('TRF-%06d', Transfer::query()->value('id')))
            ->assertJsonPath('data.status', 'IN_TRANSIT')
            ->assertJsonPath('data.from_location.id', $this->warehouse->id)
            ->assertJsonPath('data.to_location.name', 'وكالة النور')
            ->assertJsonPath('data.total_quantity', 4)
            ->assertJsonPath('data.hours_in_transit', 0)
            ->assertJsonPath('data.received_by', null)
            ->assertJsonPath('data.sample_request_id', null)
            ->assertJsonPath('data.rejected_receipts', []);

        $this->assertSame([6, 0], [$this->available($this->milk), $this->available($this->milk, $this->store)]);
        $this->assertHeldMatchesOpenHolds(4);
        $this->assertSame(2, StockMovement::query()->count());
        $this->assertSame(AuditAction::TransferCreate, AuditLog::query()->sole()->action);
        Notification::assertSentTo($this->agentUser, fn (UserNotification $notification): bool => $notification->type === NotificationType::TransferInTransit);
    }

    public function test_a_representative_is_sent_samples_with_a_201(): void
    {
        $this->send($this->bag, [$this->line($this->gift, 3)])->assertCreated()->assertJsonPath('data.to_location.type', 'REP');

        Notification::assertSentTo($this->rep, UserNotification::class);
        Notification::assertNotSentTo($this->agentUser, UserNotification::class);
    }

    public function test_every_broken_rule_comes_back_at_once_with_a_422(): void
    {
        $suspended = $this->batch('old');
        $suspended->update(['status' => BatchStatus::Suspended]);
        $this->receive($suspended, $this->warehouse, 5);

        $this->send($this->store, [
            $this->line($this->gift, 1),
            $this->line($suspended, 1),
            $this->line($this->milk, 11),
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'item_type_not_allowed_here')
            ->assertJsonValidationErrors(['lines.0.item_id', 'lines.1.batch_id', 'lines.2.quantity']);

        $this->assertSame(0, Transfer::query()->count());
    }

    public function test_each_business_rule_receives_a_422_with_its_code(): void
    {
        $this->send($this->bag, [$this->line($this->milk, 1)])->assertUnprocessable()
            ->assertJsonPath('code', 'item_type_not_allowed_here');
        $this->send($this->store, [$this->line($this->milk, 11)])->assertUnprocessable()
            ->assertJsonPath('code', 'insufficient_stock');

        $this->milk->update(['status' => BatchStatus::Suspended]);
        $this->send($this->store, [$this->line($this->milk, 1)])->assertUnprocessable()
            ->assertJsonPath('code', 'batch_suspended');
    }

    public function test_an_expired_batch_is_not_sent_and_receives_a_422_saying_why(): void
    {
        $lastDay = $this->batch('today', '2027-03-10');
        $expired = $this->batch('gone', '2027-03-09');
        $this->receive($lastDay, $this->warehouse, 5);
        $this->receive($expired, $this->warehouse, 5);

        $this->send($this->store, [$this->line($expired, 1)])->assertUnprocessable()
            ->assertJsonPath('code', 'batch_expired')
            ->assertJsonValidationErrors(['lines.0.batch_id' => '2027-03-09']);
        $this->send($this->store, [$this->line($lastDay, 1)])->assertCreated();
    }

    public function test_bad_places_and_lines_receive_a_422(): void
    {
        $this->postJson(self::URL)->assertUnprocessable()->assertJsonValidationErrors(['from_location_id', 'to_location_id', 'lines']);
        $this->send($this->warehouse, [$this->line($this->milk, 1)])->assertUnprocessable()->assertJsonValidationErrors('to_location_id');
        $this->send($this->store, [$this->line($this->milk, 1)], ['from_location_id' => $this->store->id])
            ->assertUnprocessable()->assertJsonValidationErrors('from_location_id');
        $this->send($this->store, [$this->line($this->milk, 1)], ['sample_request_id' => 7])
            ->assertUnprocessable()->assertJsonValidationErrors('sample_request_id');
        $this->send($this->store, [[...$this->line($this->milk, 1), 'batch_id' => $this->gift->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('lines.0.batch_id');
        $this->send($this->store, [$this->line($this->milk, 6), $this->line($this->milk, 6)])
            ->assertUnprocessable()->assertJsonValidationErrors('lines.1.batch_id');
    }

    public function test_a_repeated_idempotency_key_sends_once(): void
    {
        $headers = ['Idempotency-Key' => (string) Str::uuid()];

        $this->send($this->store, [$this->line($this->milk, 4)], headers: $headers)->assertCreated();
        $this->send($this->store, [$this->line($this->milk, 4)], headers: $headers)->assertCreated();

        $this->assertSame(1, Transfer::query()->count());
        $this->assertSame(6, $this->available($this->milk));
    }

    public function test_the_action_checks_the_stock_again_when_it_saves(): void
    {
        try {
            app(SaveTransfer::class)->create($this->logistics, [
                'from_location_id' => $this->warehouse->id,
                'to_location_id' => $this->store->id,
                'lines' => [$this->line($this->milk, 11)],
            ]);
            $this->fail('The transfer was saved.');
        } catch (ApiException $exception) {
            $this->assertSame(ErrorCode::InsufficientStock, $exception->errorCode);
        }

        $this->assertSame([0, 0], [Transfer::query()->count(), StockHold::query()->count()]);
    }

    public function test_the_agent_confirms_all_of_it_and_the_stock_moves(): void
    {
        // All the warehouse has: the confirmation must not be refused by its own hold.
        $id = $this->send($this->store, [$this->line($this->milk, 10)])->json('data.id');
        $this->milk->update(['status' => BatchStatus::Suspended]);
        $this->travelTo('2027-03-11 09:00:00');
        $this->signIn($this->agentUser);
        $queries = $this->recordStockQueries();

        $this->postJson(self::URL."/{$id}/receive")->assertOk()
            ->assertJsonPath('data.status', 'RECEIVED')
            ->assertJsonPath('data.received_by.id', $this->agentUser->id)
            ->assertJsonPath('data.received_at', '2027-03-11T09:00:00.000000Z')
            ->assertJsonPath('data.hours_in_transit', null);

        $this->assertBalancesLockedBeforeHoldsEnd($queries);
        $this->assertHeldMatchesOpenHolds(0);
        $this->assertSame([0, 10], [$this->available($this->milk), $this->available($this->milk, $this->store)]);
        $movement = StockMovement::query()->where('kind', StockMovementKind::Transfer)->sole();
        $this->assertEquals($movement->occurred_at, StockHold::query()->sole()->released_at);
        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::TransferReceive)->count());
    }

    public function test_a_mistake_is_cancelled_and_the_stock_returns(): void
    {
        $id = $this->send($this->store, [$this->line($this->milk, 4)])->json('data.id');
        $this->postJson(self::URL."/{$id}/cancel")->assertUnprocessable()->assertJsonValidationErrors('reason');
        $queries = $this->recordStockQueries();

        $this->postJson(self::URL."/{$id}/cancel", ['reason' => 'كمية خاطئة'])->assertOk()
            ->assertJsonPath('data.status', 'CANCELLED')
            ->assertJsonPath('data.cancelled_by.id', $this->logistics->id)
            ->assertJsonPath('data.cancel_reason', 'كمية خاطئة');

        $this->assertBalancesLockedBeforeHoldsEnd($queries);
        $this->assertHeldMatchesOpenHolds(0);
        $this->assertSame([10, 0], [$this->available($this->milk), $this->available($this->milk, $this->store)]);
        Notification::assertSentTo($this->agentUser, fn (UserNotification $notification): bool => $notification->type === NotificationType::TransferCancelled);
    }

    public function test_a_transfer_that_is_no_longer_in_transit_receives_a_409(): void
    {
        $received = $this->send($this->store, [$this->line($this->milk, 1)])->json('data.id');
        $cancelled = $this->send($this->store, [$this->line($this->milk, 1)])->json('data.id');
        $this->postJson(self::URL."/{$cancelled}/cancel", ['reason' => 'x'])->assertOk();
        $this->signIn($this->agentUser);
        $this->postJson(self::URL."/{$received}/receive")->assertOk();

        $this->postJson(self::URL."/{$received}/receive")->assertConflict()
            ->assertJsonPath('code', 'invalid_status')
            ->assertJsonPath('current_status', 'RECEIVED')
            ->assertJsonPath('changed_by.id', $this->agentUser->id);
        $this->postJson(self::URL."/{$cancelled}/receive")->assertConflict()->assertJsonPath('current_status', 'CANCELLED');

        $this->signIn($this->logistics);
        $this->postJson(self::URL."/{$received}/cancel", ['reason' => 'x'])->assertConflict()
            ->assertJsonPath('current_status', 'RECEIVED')
            ->assertJsonPath('changed_at', '2027-03-10T09:00:00.000000Z');
    }

    public function test_others_than_the_recipient_receive_a_404(): void
    {
        $toStore = $this->send($this->store, [$this->line($this->milk, 1)])->json('data.id');
        $toRep = $this->send($this->bag, [$this->line($this->gift, 1)])->json('data.id');

        $this->signIn(User::factory()->withRole(SystemRole::Agent)->create(['agent_id' => Agent::factory()->create()->id]));
        $this->getJson(self::URL)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::URL."/{$toStore}")->assertNotFound();
        $this->postJson(self::URL."/{$toStore}/receive")->assertNotFound();

        $this->signIn($this->agentUser);
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.*.id', [$toStore]);
        $this->postJson(self::URL."/{$toRep}/receive")->assertNotFound();

        $this->signIn($this->rep);
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.*.id', [$toRep]);
        $this->getJson(self::URL."/{$toRep}")->assertOk();
        $this->getJson(self::URL."/{$toStore}")->assertNotFound();
    }

    public function test_the_transfers_are_listed_newest_first_and_filtered(): void
    {
        $first = $this->send($this->store, [$this->line($this->milk, 1)])->json('data.id');
        $this->travelTo('2027-03-12 09:00:00');
        $second = $this->send($this->bag, [$this->line($this->gift, 1)])->json('data.id');
        $ids = fn (string $query): array => $this->getJson(self::URL.$query)->assertOk()->json('data.*.id');

        $this->assertSame([$second, $first], $ids(''));
        $this->assertSame([$first, $second], $ids('?sort=created_at'));
        $this->assertSame([$second, $first], $ids('?status=IN_TRANSIT'));
        $this->assertSame([], $ids('?status=RECEIVED'));
        $this->assertSame([$first], $ids("?to_location_id={$this->store->id}"));
        $this->assertSame([$second], $ids('?to_location_type=REP'));
        $this->assertSame([$first], $ids('?in_transit_over_hours=48'));
        $this->assertSame([$second], $ids('?from=2027-03-11'));
        $this->assertSame([$first], $ids('?to=2027-03-10'));
        $this->assertSame([$second], $ids('?q='.urlencode('سامر')));
        $this->assertSame([$first], $ids('?q='.urlencode('النور')));
        $this->assertSame([$first], $ids('?q='.sprintf('TRF-%06d', $first)));
        $this->assertSame([$second, $first], $ids('?q='.urlencode($this->logistics->name)));

        $this->getJson(self::URL."/{$first}")->assertOk()->assertJsonPath('data.hours_in_transit', 48);
        $this->getJson(self::URL.'/999')->assertNotFound();
    }

    public function test_the_deactivation_preview_names_what_is_on_its_way(): void
    {
        $id = $this->send($this->bag, [$this->line($this->gift, 1)])->json('data.id');
        $this->signIn(User::factory()->withRole(SystemRole::It)->create());

        $this->getJson("/api/v1/users/{$this->rep->id}/deactivation-preview")->assertOk()
            ->assertJsonPath('data.pending_documents', [['type' => 'transfer', 'id' => $id, 'status' => 'IN_TRANSIT']]);
    }

    /**
     * @return array{item_id: int, batch_id: int, quantity: int}
     */
    private function line(Batch $batch, int $quantity): array
    {
        return ['item_id' => $batch->item_id, 'batch_id' => $batch->id, 'quantity' => $quantity];
    }

    /**
     * @param  list<array<string, int>>  $lines
     * @param  array<string, mixed>  $fields
     * @param  array<string, string>  $headers
     * @return TestResponse<Response>
     */
    private function send(Location $to, array $lines, array $fields = [], array $headers = []): TestResponse
    {
        return $this->postJson(self::URL, ['from_location_id' => $this->warehouse->id, 'to_location_id' => $to->id, 'lines' => $lines, ...$fields], $headers);
    }

    private function available(Batch $batch, ?Location $at = null): int
    {
        return (int) DB::query()->fromSub(Balances::query(), 's')
            ->where(['location_id' => ($at ?? $this->warehouse)->id, 'batch_id' => $batch->id])
            ->value('quantity');
    }

    /**
     * @return \ArrayObject<int, string>
     */
    private function recordStockQueries(): \ArrayObject
    {
        $queries = new \ArrayObject;
        DB::listen(fn ($query) => $queries->append($query->sql));

        return $queries;
    }

    private function assertHeldMatchesOpenHolds(int $expected): void
    {
        $this->assertSame(
            [$expected, $expected],
            [(int) StockBalance::query()->sum('held'), (int) StockHold::query()->whereNull('released_at')->sum('quantity')],
        );
    }

    /**
     * The other order deadlocks with a transfer being created.
     *
     * @param  \ArrayObject<int, string>  $queries
     */
    private function assertBalancesLockedBeforeHoldsEnd(\ArrayObject $queries): void
    {
        $sql = $queries->getArrayCopy();
        $lock = collect($sql)->search(fn (string $query): bool => str_contains($query, '`stock_balances`') && str_ends_with($query, 'for update'));
        $end = collect($sql)->search(fn (string $query): bool => str_starts_with($query, 'update `stock_holds`'));

        // Locking holds locks the gap between them, and two senders deadlock.
        $this->assertEmpty(array_filter($sql, fn (string $query): bool => str_contains($query, 'from `stock_holds`') && str_ends_with($query, 'for update')));
        $this->assertNotFalse($lock);
        $this->assertNotFalse($end);
        $this->assertLessThan($end, $lock);
    }
}
