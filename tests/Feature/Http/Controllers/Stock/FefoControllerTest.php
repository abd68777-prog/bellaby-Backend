<?php

namespace Tests\Feature\Http\Controllers\Stock;

use App\Enums\BatchStatus;
use App\Enums\SystemRole;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class FefoControllerTest extends StockTestCase
{
    private function url(int $locationId, int $itemId, int $quantity): string
    {
        return "/api/v1/stock/fefo-suggestion?location_id={$locationId}&item_id={$itemId}&quantity={$quantity}";
    }

    public function test_the_batches_that_expire_first_are_taken_first_and_the_rest_is_short(): void
    {
        $late = $this->batch('حليب', '2028-01-01');
        $item = $late->item;
        $soon = $this->batch('حليب', '2027-04-01', $item);
        $expired = $this->batch('حليب', '2027-03-09', $item);
        $suspended = $this->batch('حليب', '2027-05-01', $item);
        $suspended->update(['status' => BatchStatus::Suspended]);

        foreach ([$late, $soon, $expired, $suspended] as $batch) {
            $this->receive($batch, $this->warehouse, 5);
        }

        $this->getJson($this->url($this->warehouse->id, $item->id, 7))->assertOk()
            ->assertJsonPath('data.*.batch.id', [$soon->id, $late->id])
            ->assertJsonPath('data.*.quantity', [5, 2])
            ->assertJsonPath('shortage', 0);
        $this->getJson($this->url($this->warehouse->id, $item->id, 30))->assertOk()->assertJsonPath('shortage', 20);
    }

    public function test_a_representative_and_an_agent_ask_about_their_own_place_only(): void
    {
        $sample = $this->sample('عينة');
        $this->receive($sample, $this->bag, 2);
        $this->signIn($this->rep);

        $this->getJson($this->url($this->bag->id, $sample->item_id, 1))->assertOk()->assertJsonPath('data.0.quantity', 1);
        $this->getJson($this->url($this->warehouse->id, $sample->item_id, 1))->assertForbidden();

        $this->signIn($this->agentUser);
        $this->getJson($this->url($this->store->id, $sample->item_id, 1))->assertOk()->assertJsonPath('shortage', 1);
        $this->getJson($this->url($this->bag->id, $sample->item_id, 1))->assertForbidden();
    }

    public function test_a_guest_receives_a_401_who_neither_sends_nor_delivers_a_403_and_wrong_input_a_422(): void
    {
        $this->signIn(User::factory()->withRole(SystemRole::Executive)->create());
        $this->getJson($this->url($this->warehouse->id, 1, 1))->assertForbidden();

        $this->signIn($this->logistics);
        // The contract names no 422.
        $this->withoutContractCheck();
        $this->getJson('/api/v1/stock/fefo-suggestion?quantity=0')->assertUnprocessable()->assertJsonValidationErrors(['location_id', 'item_id', 'quantity']);

        Auth::forgetGuards();
        $this->getJson($this->url($this->warehouse->id, 1, 1))->assertUnauthorized();
    }
}
