<?php

namespace Tests\Feature\Http\Controllers\Stock;

use App\Actions\StockLedger;
use App\Enums\StockMovementKind;
use App\Enums\StockMovementRefType;
use App\Enums\SystemRole;
use App\Models\Agent;
use App\Models\Batch;
use App\Models\Item;
use App\Models\Location;
use App\Models\StockMovement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * A warehouse, an agent and a representative to put stock in.
 */
abstract class StockTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $logistics;

    protected User $rep;

    protected User $agentUser;

    protected Location $warehouse;

    protected Location $store;

    protected Location $bag;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $agent = Agent::factory()->create(['name' => 'وكالة النور']);
        $this->logistics = User::factory()->withRole(SystemRole::Logistics)->create();
        $this->rep = User::factory()->rep()->withRole(SystemRole::Rep)->create(['name' => 'سامر']);
        $this->agentUser = User::factory()->withRole(SystemRole::Agent)->create(['agent_id' => $agent->id]);
        $this->warehouse = Location::factory()->create(['name' => 'المستودع الرئيسي']);
        $this->store = $agent->location()->sole();
        $this->bag = $this->rep->stockLocation()->sole();
        $this->signIn($this->logistics);
    }

    protected function signIn(User $user): void
    {
        // Or the guard of the earlier user would still answer.
        Auth::forgetGuards();
        $this->actingAs($user, $user->type->value === 'REP' ? 'rep' : 'clerk');
    }

    protected function batch(string $name, string $expiry = '2028-01-01', ?Item $item = null): Batch
    {
        $item ??= Item::factory()->create(['name' => $name]);

        return Batch::factory()->create(['item_id' => $item->id, 'batch_no' => "{$name}-{$expiry}", 'expiry_date' => $expiry]);
    }

    protected function sample(string $name, string $expiry = '2028-01-01'): Batch
    {
        return $this->batch($name, $expiry, Item::factory()->sample()->create(['name' => $name]));
    }

    protected function receive(Batch $batch, Location $to, int $quantity, ?string $at = null): StockMovement
    {
        return $this->move($batch, null, $to, $quantity, StockMovementKind::Receipt, $at);
    }

    protected function move(Batch $batch, ?Location $from, ?Location $to, int $quantity, StockMovementKind $kind = StockMovementKind::Transfer, ?string $at = null): StockMovement
    {
        return app(StockLedger::class)->move(
            $batch,
            $from,
            $to,
            $quantity,
            $kind,
            StockMovementRefType::Transfer,
            1,
            $this->logistics,
            $at === null ? null : CarbonImmutable::parse($at),
        );
    }
}
