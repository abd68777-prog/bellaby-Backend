<?php

namespace Tests\Feature\Http\Controllers\Stock;

use App\Actions\SaveStockReceipt;
use App\Actions\StockLedger;
use App\Enums\AuditAction;
use App\Enums\BatchStatus;
use App\Enums\ErrorCode;
use App\Enums\StockHoldKind;
use App\Enums\StockMovementKind;
use App\Enums\StockMovementRefType;
use App\Enums\SystemRole;
use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Item;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\StockReceipt;
use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

class StockReceiptControllerTest extends StockTestCase
{
    private const string URL = '/api/v1/stock-receipts';

    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->item = Item::factory()->create(['name' => 'حليب']);
    }

    public function test_a_guest_receives_a_401(): void
    {
        Auth::forgetGuards();

        $this->getJson(self::URL)->assertUnauthorized();
        $this->getJson(self::URL.'/1')->assertUnauthorized();
        $this->postJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL.'/1/reverse')->assertUnauthorized();
    }

    public function test_receiving_and_reversing_without_the_permission_receives_a_403(): void
    {
        $this->signIn(User::factory()->withRole(SystemRole::Executive)->create());
        $this->getJson(self::URL)->assertForbidden();
        $this->getJson(self::URL.'/1')->assertForbidden();
        $this->postJson(self::URL)->assertForbidden();

        $this->signIn(User::factory()->withRole(SystemRole::Supervisor)->create());
        $this->postJson(self::URL.'/1/reverse', ['reason' => 'x'])->assertForbidden();
    }

    public function test_goods_enter_the_warehouse_with_a_201(): void
    {
        $this->receipt([$this->line('LOT-1', quantity: 40), $this->line('LOT-2', quantity: 5)], ['note' => 'شحنة'])
            ->assertCreated()
            ->assertJsonPath('data.reference', sprintf('RCV-%06d', StockReceipt::query()->value('id')))
            ->assertJsonPath('data.location.id', $this->warehouse->id)
            ->assertJsonPath('data.note', 'شحنة')
            ->assertJsonPath('data.created_by.id', $this->logistics->id)
            ->assertJsonPath('data.received_on', '2027-03-10')
            ->assertJsonPath('data.lines.*.batch.batch_no', ['LOT-1', 'LOT-2'])
            ->assertJsonPath('data.lines.*.batch_created', [true, true])
            ->assertJsonPath('data.lines_count', 2)
            ->assertJsonPath('data.total_quantity', 45)
            ->assertJsonPath('data.reversed_at', null)
            ->assertJsonPath('data.reversed_by', null);

        $this->assertSame(40, $this->onHand('LOT-1'));
        $movement = StockMovement::query()->orderBy('id')->firstOrFail();
        $this->assertSame([null, $this->warehouse->id, StockMovementKind::Receipt, StockMovementRefType::StockReceipt], [
            $movement->from_location_id, $movement->to_location_id, $movement->kind, $movement->ref_type,
        ]);
        $this->assertSame(AuditAction::StockReceiptCreate, AuditLog::query()->sole()->action);
    }

    public function test_a_known_number_with_the_same_date_adds_to_its_batch_with_a_201(): void
    {
        $this->receipt([$this->line('LOT-1', quantity: 10)])->assertCreated();

        $this->receipt([$this->line('  lot-1 ', quantity: 5)])->assertCreated()
            ->assertJsonPath('data.lines.0.batch.batch_no', 'LOT-1')
            ->assertJsonPath('data.lines.0.batch_created', false);

        $this->assertSame(1, Batch::query()->count());
        $this->assertSame(15, $this->onHand('LOT-1'));
    }

    public function test_goods_recorded_late_count_from_the_day_they_arrived_with_a_201(): void
    {
        $this->receipt([$this->line('LOT-1')], ['received_on' => '2027-03-03'])->assertCreated()
            ->assertJsonPath('data.received_on', '2027-03-03');

        // Midnight in Damascus.
        $this->assertSame('2027-03-02 21:00:00', StockMovement::query()->sole()->occurred_at->format('Y-m-d H:i:s'));
    }

    public function test_every_broken_rule_comes_back_at_once_with_a_422(): void
    {
        $this->receipt(
            [$this->line('LOT-1', '2027-03-09'), $this->line('lot-1', '2027-03-09'), ['item_id' => 999, 'quantity' => 0]],
            ['location_id' => $this->store->id, 'note' => str_repeat('x', 501), 'received_on' => '2027-03-02'],
        )
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonValidationErrors([
                'location_id', 'note', 'received_on', 'lines.0.expiry_date', 'lines.1.batch_no', 'lines.1.expiry_date',
                'lines.2.item_id', 'lines.2.batch_no', 'lines.2.expiry_date', 'lines.2.quantity',
            ]);

        $this->assertSame(0, StockReceipt::query()->count());
    }

    public function test_an_empty_request_receives_a_422(): void
    {
        $this->postJson(self::URL)->assertUnprocessable()->assertJsonValidationErrors(['location_id', 'lines']);
        $this->receipt([])->assertUnprocessable()->assertJsonValidationErrors('lines');
        $this->receipt([$this->line('LOT-1')], ['received_on' => '2027-03-11'])->assertUnprocessable()->assertJsonValidationErrors('received_on');
    }

    public function test_an_item_that_is_inactive_receives_a_422(): void
    {
        $this->item->update(['is_active' => false]);

        $this->receipt([$this->line('LOT-1')])->assertUnprocessable()->assertJsonValidationErrors('lines.0.item_id');
    }

    public function test_a_batch_that_may_not_enter_receives_a_422_with_its_code(): void
    {
        Batch::factory()->create(['item_id' => $this->item->id, 'batch_no' => 'KNOWN', 'expiry_date' => '2028-01-01']);
        Batch::factory()->create(['item_id' => $this->item->id, 'batch_no' => 'STOPPED', 'expiry_date' => '2028-01-01', 'status' => BatchStatus::Suspended]);

        $this->receipt([$this->line('known', '2028-02-01')])->assertUnprocessable()
            ->assertJsonPath('code', 'batch_expiry_mismatch')->assertJsonValidationErrors('lines.0.expiry_date');
        $this->receipt([$this->line('OLD', '2027-03-09')])->assertUnprocessable()
            ->assertJsonPath('code', 'batch_expired')->assertJsonValidationErrors('lines.0.expiry_date');
        $this->receipt([$this->line('STOPPED')])->assertUnprocessable()
            ->assertJsonPath('code', 'batch_suspended')->assertJsonValidationErrors('lines.0.batch_no');
    }

    public function test_a_batch_close_to_its_end_needs_a_confirmation_or_receives_a_422(): void
    {
        foreach (['2027-03-10', '2027-05-09'] as $expiry) {
            $this->receipt([$this->line("NEAR-{$expiry}", $expiry)])->assertUnprocessable()
                ->assertJsonPath('code', 'near_expiry_confirmation_required');
            $this->receipt([$this->line("NEAR-{$expiry}", $expiry)], ['confirm_near_expiry' => true])->assertCreated();
        }

        $this->receipt([$this->line('FAR', '2027-05-10')])->assertCreated();
        // Asking to confirm would be in vain while something else is wrong.
        $this->receipt([$this->line('SOON', '2027-04-01'), $this->line('OLD', '2027-03-01')])
            ->assertUnprocessable()->assertJsonPath('code', 'batch_expired');
        $this->receipt([$this->line('SOON', '2027-04-01')], ['note' => str_repeat('x', 501)])
            ->assertUnprocessable()->assertJsonPath('code', 'validation_failed');
    }

    public function test_a_repeated_idempotency_key_receives_once(): void
    {
        $headers = ['Idempotency-Key' => (string) Str::uuid()];
        $first = $this->receipt([$this->line('LOT-1', quantity: 10)], headers: $headers)->assertCreated();

        $this->receipt([$this->line('LOT-1', quantity: 10)], headers: $headers)->assertCreated()
            ->assertJsonPath('data.id', $first->json('data.id'));

        $this->assertSame(1, StockReceipt::query()->count());
        $this->assertSame(10, $this->onHand('LOT-1'));
    }

    public function test_the_action_checks_the_batch_again_when_it_saves(): void
    {
        Batch::factory()->create(['item_id' => $this->item->id, 'batch_no' => 'KNOWN', 'expiry_date' => '2028-01-01']);

        try {
            app(SaveStockReceipt::class)->create($this->logistics, [
                'location_id' => $this->warehouse->id,
                'lines' => [$this->line('NEW'), $this->line('KNOWN', '2029-01-01')],
            ]);
            $this->fail('The receipt was saved.');
        } catch (ApiException $exception) {
            $this->assertSame(ErrorCode::BatchExpiryMismatch, $exception->errorCode);
        }

        $this->assertSame([1, 0, 0], [Batch::query()->count(), StockReceipt::query()->count(), StockMovement::query()->count()]);
    }

    public function test_the_receipts_are_listed_newest_first_and_filtered(): void
    {
        $first = $this->receipt([$this->line('AAA-1')])->json('data.id');
        $this->travelTo('2027-03-12 09:00:00');
        $second = $this->receipt([$this->line('BBB-2')])->json('data.id');
        $this->reverseAsExecutive($first)->assertOk();
        $this->signIn($this->logistics);

        $ids = fn (string $query): array => $this->getJson(self::URL.$query)->assertOk()->json('data.*.id');
        $batch = Batch::query()->where('batch_no', 'AAA-1')->value('id');

        $this->assertSame([$second, $first], $ids(''));
        $this->assertSame([$first, $second], $ids('?sort=received_at'));
        $this->assertSame([$first], $ids('?reversed=true'));
        $this->assertSame([$second], $ids('?reversed=false'));
        $this->assertSame([$second], $ids('?from=2027-03-11'));
        $this->assertSame([$first], $ids('?to=2027-03-10'));
        $this->assertSame([$first], $ids("?batch_id={$batch}"));
        $this->assertSame([$second, $first], $ids("?item_id={$this->item->id}"));
        $this->assertSame([], $ids('?item_id=999'));
        $this->assertSame([$second, $first], $ids("?location_id={$this->warehouse->id}"));
        $this->assertSame([], $ids("?location_id={$this->store->id}"));
        $this->assertSame([$second], $ids('?q=bbb'));
        $this->assertSame([$first], $ids('?q='.sprintf('RCV-%06d', $first)));
    }

    public function test_one_receipt_is_shown_and_an_unknown_one_receives_a_404(): void
    {
        $id = $this->receipt([$this->line('LOT-1')])->json('data.id');

        $this->getJson(self::URL."/{$id}")->assertOk()->assertJsonPath('data.id', $id);
        $this->getJson(self::URL.'/999')->assertNotFound();
        $this->reverseAsExecutive(999)->assertNotFound();
    }

    public function test_a_whole_receipt_is_reversed_once_and_then_receives_a_409(): void
    {
        $id = $this->receipt([$this->line('LOT-1', quantity: 10), $this->line('LOT-2', quantity: 4)])->json('data.id');
        // A suspended batch can still be taken back out.
        Batch::query()->where('batch_no', 'LOT-1')->update(['status' => BatchStatus::Suspended]);
        $executive = User::factory()->withRole(SystemRole::Executive)->create();
        $this->signIn($executive);

        $this->postJson(self::URL."/{$id}/reverse")->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson(self::URL."/{$id}/reverse", ['reason' => 'أُدخل خطأ'])->assertOk()
            ->assertJsonPath('data.reversed_by.id', $executive->id)
            ->assertJsonPath('data.reverse_reason', 'أُدخل خطأ')
            ->assertJsonPath('data.reversed_at', '2027-03-10T09:00:00.000000Z');

        $this->assertSame([0, 0], [$this->onHand('LOT-1'), $this->onHand('LOT-2')]);
        $reversals = StockMovement::query()->where('kind', StockMovementKind::Reversal)->get();
        $this->assertCount(2, $reversals);
        $this->assertSame(
            StockMovement::query()->where('kind', StockMovementKind::Receipt)->orderBy('id')->pluck('id')->all(),
            $reversals->pluck('reverses_id')->sort()->values()->all(),
        );
        $this->assertSame('أُدخل خطأ', AuditLog::query()->where('action', AuditAction::StockReceiptReverse)->sole()->after['reverse_reason']);

        $this->postJson(self::URL."/{$id}/reverse", ['reason' => 'x'])->assertConflict()->assertJsonPath('code', 'already_reversed');
    }

    public function test_a_reversal_of_stock_that_moved_on_receives_a_422_and_changes_nothing(): void
    {
        $id = $this->receipt([$this->line('LOT-1', quantity: 10), $this->line('LOT-2', quantity: 4)])->json('data.id');
        $this->move(Batch::query()->where('batch_no', 'LOT-2')->sole(), $this->warehouse, $this->store, 1);

        $this->reverseAsExecutive($id)->assertUnprocessable()
            ->assertJsonPath('code', 'insufficient_stock')
            ->assertJsonValidationErrors('lines.1.quantity')
            ->assertJsonMissingValidationErrors('lines.0.quantity');

        $this->assertSame([10, 3], [$this->onHand('LOT-1'), $this->onHand('LOT-2')]);
        $this->assertNull(StockReceipt::query()->sole()->reversed_at);
        $this->assertSame(0, StockMovement::query()->where('kind', StockMovementKind::Reversal)->count());
    }

    public function test_a_reversal_of_held_stock_receives_a_422(): void
    {
        $id = $this->receipt([$this->line('LOT-1', quantity: 10)])->json('data.id');
        app(StockLedger::class)->hold($this->warehouse, Batch::query()->sole(), 1, StockHoldKind::cases()[0], StockMovementRefType::Transfer, 1);

        $this->reverseAsExecutive($id)->assertUnprocessable()->assertJsonValidationErrors('lines.0.quantity');
    }

    /**
     * @return array{item_id: int, batch_no: string, expiry_date: string, quantity: int}
     */
    private function line(string $batchNo, string $expiry = '2028-01-01', int $quantity = 1): array
    {
        return ['item_id' => $this->item->id, 'batch_no' => $batchNo, 'expiry_date' => $expiry, 'quantity' => $quantity];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $fields
     * @param  array<string, string>  $headers
     * @return TestResponse<Response>
     */
    private function receipt(array $lines, array $fields = [], array $headers = []): TestResponse
    {
        return $this->postJson(self::URL, ['location_id' => $this->warehouse->id, 'lines' => $lines, ...$fields], $headers);
    }

    /**
     * @return TestResponse<Response>
     */
    private function reverseAsExecutive(int $id): TestResponse
    {
        $this->signIn(User::factory()->withRole(SystemRole::Executive)->create());

        return $this->postJson(self::URL."/{$id}/reverse", ['reason' => 'x']);
    }

    private function onHand(string $batchNo, ?Location $at = null): int
    {
        return (int) StockBalance::query()
            ->where('location_id', ($at ?? $this->warehouse)->id)
            ->where('batch_id', Batch::query()->where('batch_no', $batchNo)->value('id'))
            ->value('on_hand');
    }
}
