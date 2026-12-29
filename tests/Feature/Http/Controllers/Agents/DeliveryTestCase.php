<?php

namespace Tests\Feature\Http\Controllers\Agents;

use App\Models\Batch;
use App\Models\Customer;
use App\Models\Governorate;
use App\Models\ItemPrice;
use App\Models\StockBalance;
use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Http\Controllers\Stock\StockTestCase;

/**
 * An agent with a customer and priced products in their store. Today is
 * 2027-03-10.
 */
abstract class DeliveryTestCase extends StockTestCase
{
    protected const string URL = '/api/v1/deliveries';

    protected Customer $customer;

    protected Batch $serum;

    protected Batch $cream;

    protected function setUp(): void
    {
        parent::setUp();

        $agent = $this->agentUser->agent;
        $governorate = Governorate::factory()->create();
        $agent?->governorates()->attach($governorate);
        $this->customer = Customer::factory()->create(['agent_id' => $agent?->id, 'governorate_id' => $governorate->id, 'name' => 'صيدلية الأمل']);
        $this->serum = $this->priced('serum', '12.50');
        $this->cream = $this->priced('cream', '4.00');
        $this->receive($this->serum, $this->store, 100);
        $this->receive($this->cream, $this->store, 50);
        $this->signIn($this->agentUser);
    }

    protected function priced(string $name, string $price): Batch
    {
        $batch = $this->batch($name);
        ItemPrice::factory()->create(['item_id' => $batch->item_id, 'amount' => $price, 'starts_on' => '2027-01-01']);

        return $batch;
    }

    /**
     * @param  list<array{Batch, int}>  $lines
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    protected function input(array $lines = [], array $changes = []): array
    {
        return [
            'customer_id' => $this->customer->id,
            'expected_payment_date' => '2027-03-20',
            'lines' => array_map(
                fn (array $line): array => ['item_id' => $line[0]->item_id, 'batch_id' => $line[0]->id, 'quantity' => $line[1]],
                $lines ?: [[$this->serum, 10]],
            ),
            ...$changes,
        ];
    }

    /**
     * Delivers as the agent and returns the delivery's id.
     *
     * @param  list<array{Batch, int}>  $lines
     * @param  array<string, mixed>  $changes
     */
    protected function deliver(array $lines = [], array $changes = []): int
    {
        $this->signIn($this->agentUser);

        return $this->postJson(self::URL, $this->input($lines, $changes))->assertCreated()->json('data.id');
    }

    /**
     * @return TestResponse<Response>
     */
    protected function ask(int $id, string $type = 'CANCEL'): TestResponse
    {
        $this->signIn($this->agentUser);

        return $this->postJson(self::URL."/{$id}/request-approval", ['type' => $type, 'reason' => 'لم تُسلَّم']);
    }

    /**
     * @return TestResponse<Response>
     */
    protected function decide(int $id, User $by, string $decision = 'APPROVED'): TestResponse
    {
        $this->signIn($by);

        return $this->postJson(self::URL."/{$id}/decision", ['decision' => $decision]);
    }

    protected function inStore(Batch $batch): int
    {
        return (int) StockBalance::query()->where(['location_id' => $this->store->id, 'batch_id' => $batch->id])->value('on_hand');
    }
}
