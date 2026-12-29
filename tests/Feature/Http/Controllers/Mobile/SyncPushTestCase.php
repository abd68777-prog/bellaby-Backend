<?php

namespace Tests\Feature\Http\Controllers\Mobile;

use App\Actions\SaveTransfer;
use App\Enums\ListKey;
use App\Enums\SystemRole;
use App\Models\Batch;
use App\Models\Governorate;
use App\Models\ListEntry;
use App\Models\StockBalance;
use App\Models\Transfer;
use App\Models\User;
use App\Models\VisitPoint;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * The representative works in Damascus. The records are written as the app
 * writes them.
 */
abstract class SyncPushTestCase extends MobileTestCase
{
    protected const string URL = '/api/v1/mobile/sync/push';

    protected Governorate $damascus;

    protected ListEntry $pointType;

    protected ListEntry $purpose;

    protected function setUp(): void
    {
        parent::setUp();

        $this->damascus = Governorate::factory()->create();
        $this->rep->governorates()->attach($this->damascus);
        $this->pointType = ListEntry::factory()->create(['list_key' => ListKey::VisitPointTypes]);
        $this->purpose = ListEntry::factory()->create(['list_key' => ListKey::VisitPurposes]);
    }

    /**
     * @param  array<string, mixed>  $records  By the key of their list.
     * @return TestResponse<Response>
     */
    protected function push(array $records = [], int $clockAheadMinutes = 0): TestResponse
    {
        // Or the guard would answer with the representative as they were.
        Auth::forgetGuards();

        return $this->postJson(self::URL, [
            'device_time_epoch_ms' => now()->addMinutes($clockAheadMinutes)->getTimestampMs(),
            'app_version' => '1.0.0',
            ...$records,
        ]);
    }

    /**
     * @param  array<string, mixed>  $records
     * @return list<array<string, mixed>> The results.
     */
    protected function pushed(array $records): array
    {
        return $this->push($records)->assertOk()->json('results');
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed> The result of a push with one record.
     */
    protected function pushOne(string $list, array $record): array
    {
        return $this->pushed([$list => [$record]])[0];
    }

    protected function uuid(): string
    {
        return (string) Str::uuid();
    }

    /**
     * @return array<string, mixed>
     */
    protected function location(float $lat = 33.5138, float $lng = 36.2765, bool $mock = false): array
    {
        return ['lat' => $lat, 'lng' => $lng, 'accuracy_m' => 10, 'is_mock' => $mock];
    }

    /**
     * A day that began at nine in Damascus.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function start(array $overrides = []): array
    {
        return ['client_uuid' => $this->uuid(), 'started_at' => '2027-03-10T06:00:00Z', 'location' => $this->location(), 'planned_visits' => 5, ...$overrides];
    }

    /**
     * A visit that still runs; pass `ended_at` to end it.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function visit(string $session, VisitPoint|string $point, array $overrides = []): array
    {
        return [
            'client_uuid' => $this->uuid(),
            'session_client_uuid' => $session,
            ...($point instanceof VisitPoint ? ['visit_point_id' => $point->id] : ['visit_point_client_uuid' => $point]),
            'started_at' => '2027-03-10T07:00:00Z',
            'start_location' => $this->location(),
            'met' => true,
            'purpose_id' => $this->purpose->id,
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function report(string $session, array $overrides = []): array
    {
        return [
            'client_uuid' => $this->uuid(),
            'session_client_uuid' => $session,
            'top_result' => 'طلبية جديدة',
            'top_problem' => 'لا يوجد',
            'next_day_plan' => 'زيارة المزة',
            'submitted_at_device' => '2027-03-10T08:30:00Z',
            ...$overrides,
        ];
    }

    /**
     * A point at the place `location()` gives.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function point(array $attributes = []): VisitPoint
    {
        return VisitPoint::factory()->create(['governorate_id' => $this->damascus->id, 'lat' => 33.5138, 'lng' => 36.2765, ...$attributes]);
    }

    /**
     * A day that is already on the server.
     */
    protected function startedDay(): string
    {
        $start = $this->start();
        $this->pushed(['attendance_starts' => [$start]]);

        return $start['client_uuid'];
    }

    /**
     * Sent to the representative's bag from the warehouse, not yet confirmed.
     */
    protected function transfer(Batch $batch, int $quantity): Transfer
    {
        $this->receive($batch, $this->warehouse, $quantity);

        return app(SaveTransfer::class)->create($this->logistics, [
            'from_location_id' => $this->warehouse->id,
            'to_location_id' => $this->bag->id,
            'lines' => [['item_id' => $batch->item_id, 'batch_id' => $batch->id, 'quantity' => $quantity]],
        ]);
    }

    protected function monitor(): User
    {
        return User::factory()->withRole(SystemRole::Monitoring)->create();
    }

    protected function inBag(Batch $batch): int
    {
        return (int) StockBalance::query()->where(['location_id' => $this->bag->id, 'batch_id' => $batch->id])->value('on_hand');
    }
}
