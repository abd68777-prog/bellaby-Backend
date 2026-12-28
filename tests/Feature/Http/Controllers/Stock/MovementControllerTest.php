<?php

namespace Tests\Feature\Http\Controllers\Stock;

use App\Enums\StockMovementKind;
use App\Enums\SystemRole;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class MovementControllerTest extends StockTestCase
{
    private const string URL = '/api/v1/stock/movements';

    public function test_a_guest_receives_a_401_and_an_agent_a_403(): void
    {
        $this->signIn($this->agentUser);
        $this->getJson(self::URL)->assertForbidden();

        Auth::forgetGuards();
        $this->getJson(self::URL)->assertUnauthorized();
    }

    public function test_the_latest_is_first_and_a_place_filter_gives_the_direction(): void
    {
        $batch = $this->batch('حليب');
        $this->receive($batch, $this->warehouse, 10, '2027-03-01 08:00:00');
        $this->move($batch, $this->warehouse, $this->store, 4);

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.*.quantity', [4, 10])
            ->assertJsonPath('data.0.direction', null)
            ->assertJsonPath('data.0.signed_quantity', null)
            ->assertJsonPath('data.1.from_location', null)
            ->assertJsonPath('data.0.by.id', $this->logistics->id);
        $this->getJson(self::URL."?location_id={$this->warehouse->id}")->assertOk()
            ->assertJsonPath('data.*.direction', ['OUT', 'IN'])
            ->assertJsonPath('data.*.signed_quantity', [-4, 10]);
        $this->getJson(self::URL."?user_id={$this->agentUser->id}")->assertOk()->assertJsonPath('data.*.signed_quantity', [4]);
    }

    public function test_the_list_is_filtered_by_kind_item_period_and_source(): void
    {
        $batch = $this->batch('حليب');
        $this->receive($batch, $this->warehouse, 10, '2027-03-01 08:00:00');
        $this->move($batch, $this->warehouse, null, 1, StockMovementKind::Damage);
        $this->move($batch, $this->warehouse, $this->store, 2);
        $this->receive($this->batch('آخر'), $this->warehouse, 5);
        $count = fn (string $query): int => $this->getJson(self::URL.'?'.$query)->assertOk()->json('meta.total');

        $this->assertSame(2, $count('kind=DAMAGE&kind=TRANSFER'));
        $this->assertSame(3, $count("item_id={$batch->item_id}"));
        $this->assertSame(3, $count("batch_id={$batch->id}"));
        $this->assertSame(1, $count('from=2027-03-01&to=2027-03-01'));
        $this->assertSame(4, $count('ref_type=transfer&ref_id=1'));
        $this->assertSame(0, $count('location_id=999999'));
    }

    public function test_the_queries_do_not_grow_with_the_movements(): void
    {
        $this->receive($this->batch('أ'), $this->warehouse, 1);
        $this->signIn(User::factory()->withRole(SystemRole::Executive)->create());
        $this->getJson(self::URL);
        $one = $this->countQueries(fn () => $this->getJson(self::URL)->assertOk());

        $this->receive($this->batch('ب'), $this->warehouse, 1);
        $this->receive($this->batch('ج'), $this->warehouse, 1);

        $this->assertSame($one, $this->countQueries(fn () => $this->getJson(self::URL)->assertOk()->assertJsonCount(3, 'data')));
    }

    private function countQueries(Closure $request): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $request();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }
}
