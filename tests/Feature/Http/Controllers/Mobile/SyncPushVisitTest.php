<?php

namespace Tests\Feature\Http\Controllers\Mobile;

use App\Enums\BatchStatus;
use App\Enums\DiscrepancySource;
use App\Enums\PhotoStatus;
use App\Enums\UploadPurpose;
use App\Enums\VisitPointReviewState;
use App\Enums\VisitPointStatus;
use App\Enums\VisitVerification;
use App\Models\Flag;
use App\Models\StockDiscrepancy;
use App\Models\UnitCost;
use App\Models\Upload;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitPoint;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

class SyncPushVisitTest extends SyncPushTestCase
{
    private string $session;

    protected function setUp(): void
    {
        parent::setUp();

        $this->session = $this->startedDay();
    }

    public function test_a_running_visit_is_taken_then_finished_once(): void
    {
        $serum = $this->sample('serum');
        $this->receive($serum, $this->bag, 10);
        UnitCost::factory()->create(['item_id' => $serum->item_id, 'amount' => '1.25', 'starts_on' => '2027-03-01']);
        UnitCost::factory()->create(['item_id' => $serum->item_id, 'amount' => '9.00', 'starts_on' => '2027-04-01']);
        $running = $this->visit($this->session, $this->point(), [
            'samples' => [['item_id' => $serum->item_id, 'batch_id' => $serum->id, 'quantity' => 4]],
            'discussed_item_ids' => [$serum->item_id],
        ]);
        $ended = [...$running, 'ended_at' => '2027-03-10T07:25:00Z', 'end_location' => $this->location(), 'next_action' => 'عرض جديد'];

        $this->assertSame('CREATED', $this->pushOne('visits', $running)['status']);
        $this->assertSame(10, $this->inBag($serum));

        $this->assertSame('UPDATED', $this->pushOne('visits', $ended)['status']);
        $this->assertSame(6, $this->inBag($serum));

        // Nothing changes a finished visit, whatever a late copy says.
        $this->assertSame('DUPLICATE', $this->pushOne('visits', $running)['status']);
        $visit = Visit::query()->sole();
        $this->assertSame(6, $this->inBag($serum));
        $this->assertSame(['عرض جديد', 'MANUAL'], [$visit->next_action, $visit->end_source?->value]);
        $this->assertSame([[$serum->id, 4, '1.25', false]], $visit->items->map->only(['batch_id', 'quantity', 'unit_cost', 'after_suspension'])->map(array_values(...))->all());
        $this->assertSame([$serum->item_id], $visit->discussedItems->modelKeys());
        $this->assertSame([], Flag::query()->pluck('type')->all());
    }

    public function test_a_start_away_from_the_point_is_flagged_with_the_distance(): void
    {
        // About 1.1 km north of the point.
        $result = $this->pushOne('visits', $this->visit($this->session, $this->point(), ['start_location' => $this->location(33.5238)]));

        $this->assertSame(['OUT_OF_RANGE'], $result['flags']);
        $visit = Visit::query()->sole();
        $this->assertSame(VisitVerification::Flagged, $visit->verification_status);
        $this->assertSame(200, $visit->range_m_used);
        $this->assertEqualsWithDelta(1112, $visit->distance_m, 2);
    }

    public function test_a_faked_location_and_a_visit_the_device_closed_are_flagged(): void
    {
        $result = $this->pushOne('visits', $this->visit($this->session, $this->point(), [
            'start_location' => $this->location(mock: true),
            'ended_at' => '2027-03-10T09:00:00Z',
            'end_source' => 'AUTO_DEVICE',
        ]));

        $this->assertSame(['MOCK_LOCATION', 'AUTO_CLOSED'], $result['flags']);
        $this->assertSame(VisitVerification::Flagged, Visit::query()->sole()->verification_status);
    }

    public function test_a_second_visit_of_the_same_representative_within_the_window_is_flagged(): void
    {
        $point = $this->point();
        $other = User::factory()->rep()->create();
        Visit::factory()->create(['rep_id' => $other->id, 'visit_point_id' => $point->id, 'started_at' => '2027-03-09 07:00:00']);
        Visit::factory()->create(['rep_id' => $this->rep->id, 'visit_point_id' => $point->id, 'started_at' => '2027-03-01 07:00:00']);
        $elsewhere = $this->point(['name' => 'أخرى']);

        $results = $this->pushed(['visits' => [
            // The later one first: the order of the visits is what tells.
            $this->visit($this->session, $point, ['started_at' => '2027-03-10T08:00:00Z']),
            $this->visit($this->session, $point, ['started_at' => '2027-03-10T07:00:00Z']),
            $this->visit($this->session, $elsewhere),
        ]]);

        $this->assertSame([[], [], ['DUPLICATE_VISIT']], array_column($results, 'flags'));
    }

    public function test_what_was_handed_out_of_a_suspended_batch_beyond_the_balance_is_taken_and_marked(): void
    {
        $serum = $this->sample('serum');
        $this->receive($serum, $this->bag, 2);
        $serum->forceFill(['status' => BatchStatus::Suspended, 'suspended_at' => '2027-03-10 06:30:00'])->save();

        $result = $this->pushOne('visits', $this->visit($this->session, $this->point(), [
            'ended_at' => '2027-03-10T07:20:00Z',
            'samples' => [['item_id' => $serum->item_id, 'batch_id' => $serum->id, 'quantity' => 5]],
        ]));

        $this->assertSame(['CREATED', ['STOCK_DISCREPANCY']], [$result['status'], $result['flags']]);
        $this->assertSame(-3, $this->inBag($serum));
        $this->assertTrue(Visit::query()->sole()->items->sole()->after_suspension);
        $discrepancy = StockDiscrepancy::query()->sole();
        $this->assertSame([DiscrepancySource::OfflineConflict, 2, 5], [$discrepancy->source, $discrepancy->expected, $discrepancy->actual]);
        $this->assertSame(Flag::query()->sole()->id, $discrepancy->flag_id);
    }

    public function test_a_visit_to_a_merged_point_goes_to_the_one_that_stayed(): void
    {
        $kept = $this->point();
        $merged = $this->point(['status' => VisitPointStatus::Disabled, 'merged_into_id' => $kept->id]);

        $this->assertSame('CREATED', $this->pushOne('visits', $this->visit($this->session, $merged))['status']);
        $this->assertSame($kept->id, Visit::query()->sole()->visit_point_id);
    }

    public function test_a_visit_to_a_point_monitoring_refused_is_flagged(): void
    {
        $point = $this->point(['status' => VisitPointStatus::Disabled, 'review_state' => VisitPointReviewState::Rejected]);

        $this->assertSame('CREATED', $this->pushOne('visits', $this->visit($this->session, $point))['status']);
        $this->assertSame(VisitVerification::Flagged, Visit::query()->sole()->verification_status);
    }

    public function test_a_visit_is_flagged_when_its_point_is_refused_while_it_arrives(): void
    {
        $point = $this->point();
        Visit::creating(fn () => VisitPoint::query()->whereKey($point->id)->update(['review_state' => VisitPointReviewState::Rejected]));

        $this->assertSame('CREATED', $this->pushOne('visits', $this->visit($this->session, $point))['status']);
        $this->assertSame(VisitVerification::Flagged, Visit::query()->sole()->verification_status);
    }

    public function test_a_visit_that_cannot_be_recorded_is_refused(): void
    {
        $product = $this->batch('tablets');
        $point = $this->point();
        $otherDay = $this->visit($this->uuid(), $point);
        $noPoint = [...$this->visit($this->session, $point), 'visit_point_id' => 999999];
        $soldGoods = $this->visit($this->session, $point, ['samples' => [['item_id' => $product->item_id, 'batch_id' => $product->id, 'quantity' => 1]]]);
        $closedByServer = $this->visit($this->session, $point, ['ended_at' => '2027-03-10T08:00:00Z', 'end_source' => 'AUTO_SERVER']);

        $results = $this->pushed(['visits' => [$otherDay, $noPoint, $soldGoods, $closedByServer]]);

        $this->assertSame(array_fill(0, 4, 'REJECTED'), array_column($results, 'status'));
        $this->assertSame(array_fill(0, 4, 'validation_failed'), array_column(array_column($results, 'error'), 'code'));
        $this->assertSame(0, Visit::query()->count());
    }

    public function test_a_visit_is_not_lost_over_a_clock_set_back_or_an_empty_detail(): void
    {
        $serum = $this->sample('serum');

        $result = $this->pushOne('visits', $this->visit($this->session, $this->point(), [
            'ended_at' => '2027-03-10T06:00:00Z',
            'start_location' => [...$this->location(), 'is_mock' => null],
            'has_photo' => null,
            'discussed_item_ids' => [$serum->item_id, $serum->item_id],
        ]));

        $this->assertSame('CREATED', $result['status']);
        $visit = Visit::query()->sole();
        $this->assertSame('2027-03-10 07:00:00', $visit->ended_at?->toDateTimeString());
        $this->assertSame([$serum->item_id], $visit->discussedItems->modelKeys());
    }

    public function test_the_day_and_visit_of_another_representative_are_not_touched(): void
    {
        $other = User::factory()->rep()->create();
        $theirs = Visit::factory()->create(['rep_id' => $other->id, 'visit_point_id' => $this->point()->id]);

        $result = $this->pushOne('visits', $this->visit($this->session, $this->point(), [
            'client_uuid' => $theirs->client_uuid,
            'ended_at' => '2027-03-10T07:20:00Z',
        ]));

        $this->assertSame(['REJECTED', null], [$result['status'], $result['id']]);
        $this->assertNull($theirs->refresh()->ended_at);
    }

    public function test_a_photo_uploaded_before_its_visit_is_found(): void
    {
        $visit = $this->visit($this->session, $this->point(), ['has_photo' => true]);
        $this->upload($visit['client_uuid'])->assertCreated();

        $this->pushOne('visits', $visit);

        $this->assertSame(PhotoStatus::Uploaded, Visit::query()->sole()->photo_status);
    }

    public function test_a_photo_uploaded_after_its_visit_is_joined_to_it(): void
    {
        $visit = $this->visit($this->session, $this->point(), ['has_photo' => true]);
        $this->pushOne('visits', $visit);
        $this->assertSame(PhotoStatus::Pending, Visit::query()->sole()->photo_status);

        $this->upload($visit['client_uuid'])->assertCreated();

        $this->assertSame(PhotoStatus::Uploaded, Visit::query()->sole()->photo_status);
        $this->assertSame(1, Upload::query()->count());
    }

    /**
     * @return TestResponse<Response>
     */
    private function upload(string $visit): TestResponse
    {
        Storage::fake('local');
        Auth::forgetGuards();

        return $this->post('/api/v1/uploads', [
            'file' => UploadedFile::fake()->image('shop.jpg', 50, 50),
            'purpose' => UploadPurpose::VisitPhoto->value,
            'visit_client_uuid' => $visit,
        ], ['Accept' => 'application/json']);
    }
}
