<?php

namespace Tests\Feature\Actions;

use App\Actions\StockLedger;
use App\Enums\ErrorCode;
use App\Enums\StockHoldKind;
use App\Enums\StockMovementKind;
use App\Enums\StockMovementRefType;
use App\Exceptions\ApiException;
use App\Models\Agent;
use App\Models\Batch;
use App\Models\Item;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockLedgerTest extends TestCase
{
    use RefreshDatabase;

    private StockLedger $ledger;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ledger = app(StockLedger::class);
        $this->user = User::factory()->create();
    }

    private function move(Batch $batch, ?Location $from, ?Location $to, int $quantity, ?int $reversesId = null): StockMovement
    {
        return $this->ledger->move($batch, $from, $to, $quantity, StockMovementKind::Transfer, StockMovementRefType::Transfer, 1, $this->user, reversesId: $reversesId);
    }

    private function onHand(Location $location, Batch $batch): int
    {
        return (int) StockBalance::query()->where(['location_id' => $location->id, 'batch_id' => $batch->id])->value('on_hand');
    }

    private function assertRefused(ErrorCode $code, callable $change): void
    {
        try {
            $change();
            $this->fail('Nothing was refused.');
        } catch (ApiException $exception) {
            $this->assertSame($code, $exception->errorCode);
        }
    }

    public function test_a_movement_changes_the_ledger_and_both_balances_and_a_reversal_undoes_it(): void
    {
        [$from, $to] = Location::factory()->count(2)->create()->all();
        $batch = Batch::factory()->create();
        $this->move($batch, null, $from, 10);

        $movement = $this->move($batch, $from, $to, 4);
        $this->assertSame([6, 4], [$this->onHand($from, $batch), $this->onHand($to, $batch)]);

        $this->move($batch, $to, $from, 4, $movement->id);
        $this->assertSame([10, 0], [$this->onHand($from, $batch), $this->onHand($to, $batch)]);
        $this->assertSame(3, StockMovement::query()->count());
    }

    public function test_more_than_is_available_is_refused_and_nothing_is_written(): void
    {
        [$from, $to] = Location::factory()->count(2)->create()->all();
        $batch = Batch::factory()->create();
        $this->move($batch, null, $from, 10);
        $this->ledger->hold($from, $batch, 7, StockHoldKind::InTransit, StockMovementRefType::Transfer, 9);

        $this->assertRefused(ErrorCode::InsufficientStock, fn () => $this->move($batch, $from, $to, 4));
        $this->assertRefused(ErrorCode::InsufficientStock, fn () => $this->ledger->hold($from, $batch, 4, StockHoldKind::Damage, StockMovementRefType::DamageReport, 1));
        $this->assertSame(1, StockMovement::query()->count());

        $this->ledger->release(StockMovementRefType::Transfer, 9);
        $this->move($batch, $from, $to, 4);
        $this->assertSame(6, $this->onHand($from, $batch));
    }

    public function test_only_a_representative_goes_below_zero(): void
    {
        $bag = User::factory()->rep()->create()->stockLocation()->sole();
        $sample = Batch::factory()->create(['item_id' => Item::factory()->sample()]);

        $this->move($sample, $bag, null, 3);

        $this->assertSame(-3, $this->onHand($bag, $sample));
    }

    public function test_each_place_takes_the_item_types_it_holds(): void
    {
        $bag = User::factory()->rep()->create()->stockLocation()->sole();
        $store = Agent::factory()->create()->location()->sole();
        $product = Batch::factory()->create();
        $sample = Batch::factory()->create(['item_id' => Item::factory()->sample()]);

        $this->assertRefused(ErrorCode::ItemTypeNotAllowedHere, fn () => $this->move($product, null, $bag, 1));
        $this->assertRefused(ErrorCode::ItemTypeNotAllowedHere, fn () => $this->move($sample, null, $store, 1));
        $this->move($product, null, $store, 1);
        $this->move($sample, null, $bag, 1);
    }

    public function test_a_representative_has_a_place_that_follows_the_account(): void
    {
        $rep = User::factory()->rep()->create();
        $this->assertTrue($rep->stockLocation()->sole()->is_active);

        $rep->forceFill(['deactivated_at' => now()])->save();
        $this->assertFalse($rep->stockLocation()->sole()->is_active);

        $this->assertNull(User::factory()->create()->stockLocation()->first());
    }
}
