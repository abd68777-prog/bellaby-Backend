<?php

namespace Tests\Feature\Http\Controllers\Field;

use App\Enums\AuditAction;
use App\Enums\FlagRefType;
use App\Enums\FlagStatus;
use App\Enums\FlagType;
use App\Enums\ItemType;
use App\Enums\PhotoStatus;
use App\Enums\SystemRole;
use App\Enums\UploadPurpose;
use App\Enums\VisitPointReviewState;
use App\Enums\VisitVerification;
use App\Http\Controllers\Field\VisitController;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Flag;
use App\Models\Governorate;
use App\Models\Item;
use App\Models\Upload;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitItem;
use App\Models\VisitPoint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Http\Controllers\Stock\StockTestCase;

class VisitControllerTest extends StockTestCase
{
    private const string URL = '/api/v1/visits';

    private User $monitoring;

    private Governorate $aleppo;

    private Governorate $homs;

    private VisitPoint $point;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->aleppo = Governorate::factory()->create(['name' => 'حلب']);
        $this->homs = Governorate::factory()->create(['name' => 'حمص']);
        $this->rep->governorates()->attach($this->aleppo);
        $this->monitoring = User::factory()->withRole(SystemRole::Monitoring)->create();
        $this->point = VisitPoint::factory()->create(['name' => 'صيدلية الشفاء', 'governorate_id' => $this->aleppo->id]);
        $this->signIn($this->monitoring);
    }

    public function test_a_guest_receives_a_401(): void
    {
        Auth::forgetGuards();

        foreach (['', '/map', '/1'] as $path) {
            $this->getJson(self::URL.$path)->assertUnauthorized();
        }

        $this->postJson(self::URL.'/1/decision')->assertUnauthorized();
    }

    public function test_each_route_receives_a_403_without_its_permission(): void
    {
        $visit = $this->visit();
        $this->signIn(User::factory()->withRole(SystemRole::Accounting)->create());

        foreach (['', '/map', "/{$visit->id}"] as $path) {
            $this->getJson(self::URL.$path)->assertForbidden();
        }

        $this->postJson(self::URL."/{$visit->id}/decision")->assertForbidden();

        // Following the visits is not deciding on them.
        $this->signIn(User::factory()->withRole(SystemRole::ScientificManager)->create());
        $this->postJson(self::URL."/{$visit->id}/decision", ['decision' => 'CONFIRMED'])->assertForbidden();
    }

    public function test_a_visit_is_shown_with_everything_recorded_in_it(): void
    {
        $visit = $this->visit([
            'started_at' => '2027-03-09 22:30:00',
            'ended_at' => '2027-03-09 22:55:40',
            'end_lat' => 33.514, 'end_lng' => 36.277, 'end_accuracy_m' => 8, 'end_is_mock' => false,
            'end_source' => 'MANUAL',
            'distance_m' => 35.5,
            'verification_status' => VisitVerification::Flagged,
            'follow_up_date' => '2027-03-20',
            'photo_status' => PhotoStatus::Uploaded,
        ]);
        $this->handOut($visit, ItemType::Sample, '1.25');
        $this->handOut($visit, ItemType::Promo, null);
        $visit->discussedItems()->attach(Item::factory()->create());
        $photo = $this->photo($visit, $this->rep);
        $this->photo($visit, User::factory()->rep()->create());
        $flag = $this->flag($visit, FlagType::OutOfRange);

        $this->signIn(User::factory()->withRole(SystemRole::Executive)->create());

        $this->getJson(self::URL."/{$visit->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'COMPLETED')
            ->assertJsonPath('data.duration_minutes', 25)
            ->assertJsonPath('data.session_id', $visit->attendance_session_id)
            ->assertJsonPath('data.visit_point.name', 'صيدلية الشفاء')
            ->assertJsonCount(1, 'data.samples')
            ->assertJsonPath('data.samples.0.unit_cost', '1.25')
            ->assertJsonPath('data.promo_materials.0.unit_cost', null)
            ->assertJsonCount(1, 'data.discussed_items')
            // Another user's upload that names the visit is not its photo.
            ->assertJsonPath('data.photos.*.upload_id', [$photo->id])
            ->assertJsonPath('data.flags.0.id', $flag->id)
            // By the Damascus day it started.
            ->assertJsonPath('data.flags.0.ref.title', 'زيارة صيدلية الشفاء — 2027-03-10')
            ->assertJsonPath('data.decided_by', null);
    }

    public function test_costs_are_left_out_for_those_who_manage_neither_items_nor_budgets(): void
    {
        $visit = $this->visit();
        $this->handOut($visit, ItemType::Sample, '1.25');

        $this->withoutContractFields('data.samples.*.unit_cost')->getJson(self::URL."/{$visit->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.samples')
            ->assertJsonMissingPath('data.samples.0.unit_cost');
    }

    public function test_a_representative_sees_their_own_visits_without_the_flags(): void
    {
        $own = $this->visit(['verification_status' => VisitVerification::Flagged]);
        $this->flag($own, FlagType::MockLocation);
        $other = $this->visit(['rep_id' => User::factory()->rep()->create()->id]);
        $this->signIn($this->rep);

        $this->getJson(self::URL."/{$own->id}")
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'FLAGGED')
            ->assertJsonPath('data.status', 'IN_PROGRESS')
            ->assertJsonPath('data.duration_minutes', null)
            ->assertJsonPath('data.flags', []);
        $this->getJson(self::URL."/{$other->id}")->assertNotFound();
    }

    public function test_a_supervisor_sees_the_visits_of_the_representatives_of_their_governorates(): void
    {
        $abroad = VisitPoint::factory()->create(['governorate_id' => $this->homs->id]);
        $visit = $this->visit(['visit_point_id' => $abroad->id]);
        $stranger = User::factory()->rep()->create();
        $stranger->governorates()->attach($this->homs);
        $other = $this->visit(['rep_id' => $stranger->id]);
        $supervisor = User::factory()->withRole(SystemRole::Supervisor)->create();
        $supervisor->governorates()->attach($this->aleppo);
        $this->signIn($supervisor);

        // Whose visit it is counts, not where the point is.
        $this->assertSame([$visit->id], $this->ids());
        $this->getJson(self::URL.'/map')->assertOk()->assertJsonPath('data.*.id', [$visit->id]);
        $this->getJson(self::URL."/{$other->id}")->assertNotFound();
    }

    public function test_a_sales_manager_sees_the_visits_of_customers_only(): void
    {
        $linked = VisitPoint::factory()->create(['governorate_id' => $this->aleppo->id]);
        Customer::factory()->create(['governorate_id' => $this->aleppo->id, 'visit_point_id' => $linked->id]);
        $ofCustomer = $this->visit(['visit_point_id' => $linked->id]);
        $other = $this->visit();
        $this->signIn(User::factory()->withRole(SystemRole::SalesManager)->create());

        $this->assertSame([$ofCustomer->id], $this->ids());
        $this->getJson(self::URL."/{$ofCustomer->id}")->assertOk();
        $this->getJson(self::URL."/{$other->id}")->assertNotFound();
        $this->getJson(self::URL.'/map')->assertForbidden();
    }

    public function test_the_list_shows_rejected_visits_too_newest_first(): void
    {
        $older = $this->visit(['started_at' => '2027-03-01 09:00:00', 'verification_status' => VisitVerification::Rejected]);
        $newer = $this->visit(['started_at' => '2027-03-02 09:00:00']);

        $this->assertSame([$newer->id, $older->id], $this->ids());
        $this->assertSame([$older->id, $newer->id], $this->ids('?sort=started_at'));
    }

    public function test_the_list_and_the_map_take_the_same_filters(): void
    {
        $away = VisitPoint::factory()->create(['governorate_id' => $this->homs->id]);
        $customer = Customer::factory()->create(['governorate_id' => $this->homs->id, 'visit_point_id' => $away->id]);
        $stranger = User::factory()->rep()->create();
        $first = $this->visit(['started_at' => '2027-03-01 09:00:00']);
        $second = $this->visit([
            'rep_id' => $stranger->id,
            'visit_point_id' => $away->id,
            'started_at' => '2027-03-02 21:30:00',
            'start_lat' => 34.7, 'start_lng' => 36.7,
            'verification_status' => VisitVerification::Flagged,
            'photo_status' => PhotoStatus::Pending,
        ]);
        $third = $this->visit(['started_at' => '2027-03-05 09:00:00', 'verification_status' => VisitVerification::Rejected]);

        $expected = [
            "rep_id={$stranger->id}" => [$second->id],
            "visit_point_id={$away->id}" => [$second->id],
            "governorate_id={$this->aleppo->id}" => [$third->id, $first->id],
            "customer_id={$customer->id}" => [$second->id],
            'photo_status=PENDING' => [$second->id],
            'verification_status=FLAGGED&verification_status=REJECTED' => [$third->id, $second->id],
            'verification_status[]=OK' => [$first->id],
            // Business days: 21:30 UTC is already the next one in Damascus.
            'from=2027-03-03&to=2027-03-03' => [$second->id],
            'bbox=36.5,34.5,37,35' => [$second->id],
        ];

        foreach ($expected as $query => $ids) {
            $this->assertSame($ids, $this->ids("?{$query}"), $query);
        }

        // The map takes all of these but the customer and the photo.
        foreach (array_diff_key($expected, ["customer_id={$customer->id}" => 1, 'photo_status=PENDING' => 1]) as $query => $ids) {
            $this->getJson(self::URL."/map?{$query}")->assertOk()->assertJsonPath('data.*.id', $ids);
        }
    }

    public function test_the_filters_are_checked(): void
    {
        $this->getJson(self::URL.'?verification_status=DONE&photo_status=LOST&bbox=1,2,3&sort=rep_id')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['verification_status.0', 'photo_status', 'bbox', 'sort']);
    }

    public function test_the_map_shows_where_each_visit_started_and_ended(): void
    {
        $visit = $this->visit(['end_lat' => 33.6, 'end_lng' => 36.3]);
        $open = $this->visit(['started_at' => '2027-03-01 09:00:00']);

        $this->getJson(self::URL.'/map')
            ->assertOk()
            ->assertJsonPath('truncated', false)
            ->assertJsonPath('data.0', [
                'id' => $visit->id,
                'rep_id' => $this->rep->id,
                'visit_point_id' => $this->point->id,
                'started_at' => '2027-03-10T09:00:00Z',
                'start' => ['lat' => 33.5138, 'lng' => 36.2765],
                'end' => ['lat' => 33.6, 'lng' => 36.3],
                'point' => ['lat' => $this->point->refresh()->lat, 'lng' => $this->point->lng],
                'verification_status' => 'OK',
            ])
            ->assertJsonPath('data.1.id', $open->id)
            ->assertJsonPath('data.1.end', null);
    }

    public function test_the_map_says_when_it_left_visits_out(): void
    {
        $visit = $this->visit();
        $row = collect($visit->getAttributes())->except(['id', 'client_uuid'])->all();

        foreach (array_chunk(array_fill(0, VisitController::ON_THE_MAP, $row), 500) as $rows) {
            DB::table('visits')->insert($rows);
        }

        $this->withoutContractCheck()->getJson(self::URL.'/map')
            ->assertOk()
            ->assertJsonPath('truncated', true)
            ->assertJsonCount(VisitController::ON_THE_MAP, 'data');
    }

    public function test_the_list_asks_the_same_queries_however_long_it_is(): void
    {
        $add = function (): void {
            $visit = $this->visit(['verification_status' => VisitVerification::Flagged]);
            $this->handOut($visit, ItemType::Sample, '1.00');
            $this->flag($visit, FlagType::OutOfRange);
            $this->photo($visit, $this->rep);
        };
        $count = function (): int {
            // Or what the user may do is read for the first call only.
            $this->signIn($this->monitoring->fresh());
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->withoutContractFields('data.*.samples.*.unit_cost')->getJson(self::URL)->assertOk();

            return count(DB::getQueryLog());
        };
        $add();
        // The first call also fills the permissions cache.
        $count();
        $one = $count();
        $add();
        $add();

        $this->assertSame($one, $count());
    }

    public function test_confirming_a_visit_clears_its_flags(): void
    {
        $visit = $this->visit(['verification_status' => VisitVerification::Flagged]);
        $open = $this->flag($visit, FlagType::OutOfRange);
        $gone = $this->flag($visit, FlagType::PhotoPending, ['status' => FlagStatus::AutoCleared]);
        $stock = Flag::factory()->create(['type' => FlagType::StockDiscrepancy, 'ref_type' => FlagRefType::StockDiscrepancy, 'ref_id' => $visit->id]);

        $this->postJson(self::URL."/{$visit->id}/decision", ['decision' => 'CONFIRMED'])
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'CONFIRMED')
            ->assertJsonPath('data.decided_by.id', $this->monitoring->id)
            ->assertJsonPath('data.decided_at', '2027-03-10T09:00:00Z')
            ->assertJsonPath('data.flags.0.status', 'CLEARED')
            ->assertJsonPath('data.flags.0.closed_by.id', $this->monitoring->id);

        $this->assertNull($open->refresh()->due_at);
        $this->assertSame(FlagStatus::AutoCleared, $gone->refresh()->status);
        // The short stock is settled on its own.
        $this->assertSame(FlagStatus::Open, $stock->refresh()->status);
        $audit = AuditLog::query()->where('action', AuditAction::VisitDecide)->sole();
        $this->assertSame([$visit->id, 'CONFIRMED'], [$audit->entity_id, $audit->after['verification_status']]);
    }

    public function test_rejecting_a_visit_confirms_its_flags(): void
    {
        $visit = $this->visit(['verification_status' => VisitVerification::Flagged]);
        $flag = $this->flag($visit, FlagType::MockLocation);

        $this->postJson(self::URL."/{$visit->id}/decision", ['decision' => 'REJECTED', 'reason' => 'لم يكن هناك'])
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'REJECTED')
            ->assertJsonPath('data.decision_reason', 'لم يكن هناك');

        $this->assertSame([FlagStatus::Confirmed, 'لم يكن هناك'], [$flag->refresh()->status, $flag->note]);
    }

    public function test_the_decision_is_checked(): void
    {
        $visit = $this->visit(['verification_status' => VisitVerification::Flagged]);

        $this->postJson(self::URL."/{$visit->id}/decision", ['decision' => 'OK'])->assertUnprocessable()->assertJsonValidationErrors(['decision']);
        $this->postJson(self::URL."/{$visit->id}/decision", ['decision' => 'REJECTED'])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $this->postJson(self::URL.'/999/decision', ['decision' => 'CONFIRMED'])->assertNotFound();

        $this->assertNull($visit->refresh()->decided_at);
    }

    public function test_a_decided_visit_is_not_decided_again(): void
    {
        $visit = $this->visit(['verification_status' => VisitVerification::Flagged]);
        $this->postJson(self::URL."/{$visit->id}/decision", ['decision' => 'CONFIRMED'])->assertOk();

        $this->postJson(self::URL."/{$visit->id}/decision", ['decision' => 'REJECTED', 'reason' => 'x'])
            ->assertConflict()
            ->assertJsonPath('code', 'already_decided')
            ->assertJsonPath('current_status', 'CONFIRMED')
            ->assertJsonPath('decided_by.id', $this->monitoring->id);

        $this->assertSame(VisitVerification::Confirmed, $visit->refresh()->verification_status);
    }

    public function test_a_visit_that_waits_for_no_decision_is_not_decided(): void
    {
        $visit = $this->visit();

        $this->postJson(self::URL."/{$visit->id}/decision", ['decision' => 'REJECTED', 'reason' => 'x'])
            ->assertConflict()
            ->assertJsonPath('code', 'invalid_status')
            ->assertJsonPath('current_status', 'OK');
    }

    public function test_a_visit_rejected_with_its_point_counts_as_decided(): void
    {
        $visit = $this->visit(['verification_status' => VisitVerification::Flagged]);
        $this->postJson("/api/v1/visit-points/{$this->point->id}/reject-visits", ['reason' => 'جهة وهمية'])->assertOk();

        $this->postJson(self::URL."/{$visit->id}/decision", ['decision' => 'CONFIRMED'])
            ->assertConflict()
            ->assertJsonPath('code', 'already_decided')
            ->assertJsonPath('current_status', 'REJECTED');
    }

    public function test_a_visit_held_for_its_rejected_point_alone_is_decided(): void
    {
        $this->point->update(['review_state' => VisitPointReviewState::Rejected]);
        $visit = $this->visit(['verification_status' => VisitVerification::Flagged]);

        $this->postJson(self::URL."/{$visit->id}/decision", ['decision' => 'CONFIRMED'])
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'CONFIRMED')
            ->assertJsonPath('data.flags', []);
    }

    /**
     * @return list<int>
     */
    private function ids(string $query = ''): array
    {
        return array_column($this->getJson(self::URL.$query)->assertOk()->json('data'), 'id');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function visit(array $attributes = []): Visit
    {
        return Visit::factory()->inSession()->create(['rep_id' => $this->rep->id, 'visit_point_id' => $this->point->id, ...$attributes]);
    }

    private function handOut(Visit $visit, ItemType $type, ?string $unitCost): void
    {
        $batch = $this->batch(fake()->unique()->word(), item: Item::factory()->create(['type' => $type]));

        VisitItem::factory()->create(['visit_id' => $visit->id, 'batch_id' => $batch->id, 'unit_cost' => $unitCost]);
    }

    private function photo(Visit $visit, User $by): Upload
    {
        return Upload::factory()->create(['user_id' => $by->id, 'purpose' => UploadPurpose::VisitPhoto, 'visit_client_uuid' => $visit->client_uuid]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function flag(Visit $visit, FlagType $type, array $attributes = []): Flag
    {
        return Flag::factory()->create(['type' => $type, 'subject_user_id' => $visit->rep_id, 'ref_type' => FlagRefType::Visit, 'ref_id' => $visit->id, ...$attributes]);
    }
}
