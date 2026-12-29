<?php

namespace Tests\Feature\Http\Controllers\Monitoring;

use App\Enums\FlagRefType;
use App\Enums\FlagStatus;
use App\Enums\FlagType;
use App\Enums\SystemRole;
use App\Models\AttendanceSession;
use App\Models\Flag;
use App\Models\Governorate;
use App\Models\Investigation;
use App\Models\StockDiscrepancy;
use App\Models\SyncBatch;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitPoint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Http\Controllers\Stock\StockTestCase;

class FlagControllerTest extends StockTestCase
{
    private const string URL = '/api/v1/qa-flags';

    private User $monitoring;

    protected function setUp(): void
    {
        parent::setUp();

        $this->monitoring = User::factory()->withRole(SystemRole::Monitoring)->create(['name' => 'هالة']);
        $this->signIn($this->monitoring);
    }

    public function test_a_guest_receives_a_401(): void
    {
        Auth::forgetGuards();

        foreach (['', '/subjects', '/1'] as $path) {
            $this->getJson(self::URL.$path)->assertUnauthorized();
        }
    }

    public function test_each_route_receives_a_403_without_its_permission(): void
    {
        $flag = $this->flag();
        $this->signIn(User::factory()->withRole(SystemRole::Accounting)->create());

        foreach (['', '/subjects', "/{$flag->id}"] as $path) {
            $this->getJson(self::URL.$path)->assertForbidden();
        }
    }

    public function test_a_flag_that_does_not_exist_receives_a_404(): void
    {
        $this->getJson(self::URL.'/999')->assertNotFound();
    }

    public function test_an_open_flag_is_shown_with_its_record(): void
    {
        $point = VisitPoint::factory()->create(['name' => 'صيدلية الشفاء']);
        // By the Damascus day it started.
        $visit = Visit::factory()->create(['rep_id' => $this->rep->id, 'visit_point_id' => $point->id, 'started_at' => '2027-03-09 22:30:00', 'ended_at' => '2027-03-09 22:55:00', 'distance_m' => 640.2]);
        $flag = $this->flag(['type' => FlagType::OutOfRange, 'ref_id' => $visit->id, 'details' => ['distance_m' => 640, 'range_m' => 200], 'due_at' => '2027-03-13 09:00:00']);

        $this->getJson(self::URL."/{$flag->id}")
            ->assertOk()
            ->assertJsonPath('data.type', 'OUT_OF_RANGE')
            ->assertJsonPath('data.status', 'OPEN')
            ->assertJsonPath('data.subject_user', ['id' => $this->rep->id, 'name' => 'سامر'])
            ->assertJsonPath('data.details.distance_m', 640)
            ->assertJsonPath('data.details.range_m', 200)
            ->assertJsonPath('data.due_at', '2027-03-13T09:00:00Z')
            ->assertJsonPath('data.closed_by', null)
            ->assertJsonPath('data.handling_work_hours', null)
            ->assertJsonPath('data.investigation_id', null)
            ->assertJsonPath('data.ref.title', 'زيارة صيدلية الشفاء — 2027-03-10')
            ->assertJsonPath('data.ref.owner.id', $this->rep->id)
            ->assertJsonPath('data.ref.occurred_at', '2027-03-09T22:30:00Z')
            ->assertJsonPath('data.ref.fields.1', ['label' => 'المدة', 'value' => '25 دقيقة'])
            ->assertJsonPath('data.ref.fields.2', ['label' => 'البعد عن الجهة', 'value' => '640 م']);
    }

    public function test_a_closed_flag_tells_the_work_hours_it_took(): void
    {
        // From Thursday 12:00 to Saturday 13:30 in Damascus, over a Friday.
        $closed = $this->flag(['status' => FlagStatus::Escalated, 'created_at' => '2027-03-04 09:00:00', 'closed_at' => '2027-03-06 10:30:00', 'closed_by' => $this->monitoring->id, 'due_at' => null]);
        $investigation = Investigation::factory()->create(['opened_from_flag_id' => $closed->id]);
        $gone = $this->flag(['status' => FlagStatus::AutoCleared, 'closed_at' => now(), 'due_at' => null]);

        $this->getJson(self::URL."/{$closed->id}")
            ->assertOk()
            ->assertJsonPath('data.handling_work_hours', 25.5)
            ->assertJsonPath('data.closed_by.name', 'هالة')
            ->assertJsonPath('data.investigation_id', $investigation->id);
        // Nobody handled it.
        $this->getJson(self::URL."/{$gone->id}")->assertOk()->assertJsonPath('data.handling_work_hours', null);
    }

    public function test_an_investigation_is_not_told_to_those_who_may_not_see_the_files(): void
    {
        $visit = Visit::factory()->inSession()->create(['rep_id' => $this->rep->id]);
        $flag = $this->flag(['ref_id' => $visit->id, 'status' => FlagStatus::Escalated, 'closed_at' => now(), 'closed_by' => $this->monitoring->id]);
        $investigation = Investigation::factory()->create(['opened_from_flag_id' => $flag->id]);
        $this->getJson("/api/v1/visits/{$visit->id}")->assertOk()->assertJsonPath('data.flags.0.investigation_id', $investigation->id);

        $this->signIn(User::factory()->withRole(SystemRole::ScientificManager)->create());

        $this->getJson("/api/v1/visits/{$visit->id}")
            ->assertOk()
            ->assertJsonPath('data.flags.0.id', $flag->id)
            ->assertJsonPath('data.flags.0.investigation_id', null);
    }

    public function test_every_kind_of_record_is_summarised(): void
    {
        $this->rep->governorates()->attach(Governorate::factory()->create());
        $flags = $this->oneOfEachKind();

        $rows = array_column($this->getJson(self::URL)->assertOk()->json('data'), 'ref', 'id');

        $this->assertSame([
            'visit' => 'زيارة الأمل — 2027-03-10',
            'attendance_session' => 'دوام سامر — 2027-03-10',
            'visit_point' => 'جهة الأمل',
            'stock_discrepancy' => 'فرق serum — وكالة النور',
            'sync_batch' => 'مزامنة سامر — 2027-03-10',
            'user' => 'غياب سامر — 2027-03-09',
        ], array_map(fn (Flag $flag): string => $rows[$flag->id]['title'], $flags));
        $this->assertSame($this->agentUser->id, $rows[$flags['stock_discrepancy']->id]['owner']['id']);
        $this->assertNull($rows[$flags['user']->id]['occurred_at']);
    }

    public function test_the_list_takes_as_many_queries_however_long_it_is(): void
    {
        $this->oneOfEachKind();
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::URL.'?per_page=100')->assertOk();

            return count(DB::getQueryLog());
        };
        $count();
        $short = $count();

        $this->travel(1)->days();
        $this->oneOfEachKind();
        $this->travel(1)->days();
        $this->oneOfEachKind();

        $this->assertSame($short, $count());
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('filters')]
    public function test_the_list_is_filtered(string $query, array $expected): void
    {
        $other = User::factory()->rep()->create();
        $flags = [
            // Wednesday 12:00: eight work hours end at 17:00Z.
            'near' => $this->flag(['due_at' => '2027-03-10 17:00:00']),
            'late' => $this->flag(['type' => FlagType::OutOfRange, 'due_at' => '2027-03-01 09:00:00']),
            'far' => $this->flag(['due_at' => '2027-03-10 17:00:01', 'subject_user_id' => $other->id]),
            'cleared' => $this->flag(['status' => FlagStatus::Cleared, 'closed_by' => $this->monitoring->id, 'closed_at' => now(), 'due_at' => null]),
            'confirmed' => $this->flag(['status' => FlagStatus::Confirmed, 'closed_by' => $this->monitoring->id, 'closed_at' => now(), 'due_at' => null]),
            // 2027-03-02 in Damascus.
            'old' => $this->flag(['created_at' => '2027-03-01 21:00:00', 'ref_type' => FlagRefType::AttendanceSession, 'ref_id' => 7]),
        ];

        $ids = array_column($this->getJson(self::URL.'?'.str_replace('{other}', (string) $other->id, $query))->assertOk()->json('data'), 'id');

        $this->assertEqualsCanonicalizing($expected, array_map(fn (int $id): string => (string) array_search($id, array_map(fn (Flag $flag): int => $flag->id, $flags), true), $ids));
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function filters(): array
    {
        return [
            'type' => ['type=OUT_OF_RANGE', ['late']],
            'subject' => ['subject_user_id={other}', ['far']],
            'record' => ['ref_type=attendance_session&ref_id=7', ['old']],
            'several statuses' => ['status=CLEARED&status=CONFIRMED', ['cleared', 'confirmed']],
            'near the deadline or past it' => ['near_deadline=true', ['near', 'late']],
            'not near the deadline' => ['near_deadline=false', ['far', 'cleared', 'confirmed', 'old']],
            'period' => ['from=2027-03-02&to=2027-03-02', ['old']],
            'before the period' => ['to=2027-03-01', []],
        ];
    }

    public function test_an_invalid_filter_receives_a_422(): void
    {
        $this->getJson(self::URL.'?type=X&status=Y&ref_type=Z&near_deadline=maybe&sort=name')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type', 'status.0', 'ref_type', 'near_deadline', 'sort']);
        $this->getJson(self::URL.'/subjects?status=Y&type=X')->assertUnprocessable()->assertJsonValidationErrors(['status.0', 'type']);
    }

    public function test_the_list_goes_from_the_newest_or_by_deadline(): void
    {
        $soon = $this->flag(['due_at' => '2027-03-11 09:00:00', 'created_at' => '2027-03-08 09:00:00']);
        $closed = $this->flag(['due_at' => null, 'status' => FlagStatus::Cleared, 'closed_at' => now(), 'created_at' => '2027-03-07 09:00:00']);
        $later = $this->flag(['due_at' => '2027-03-14 09:00:00', 'created_at' => '2027-03-09 09:00:00']);

        $this->getJson(self::URL)->assertJsonPath('data.*.id', [$later->id, $soon->id, $closed->id]);
        $this->getJson(self::URL.'?sort=due_at')->assertJsonPath('data.*.id', [$soon->id, $later->id, $closed->id]);
    }

    public function test_the_flags_of_a_person_stay_on_one_page(): void
    {
        [$most, $some, $none] = User::factory()->rep()->count(3)->create()->all();
        $of = fn (User $user, int $count, array $attributes = []): array => array_map(fn (int $day): int => $this->flag(['subject_user_id' => $user->id, 'created_at' => "2027-03-0{$day} 09:00:00", ...$attributes])->id, range($count, 1));
        $closed = ['status' => FlagStatus::Cleared, 'closed_at' => now(), 'due_at' => null];
        $noneIds = $of($none, 2, $closed);
        $someIds = $of($some, 2);
        $mostIds = $of($most, 3);
        $page = fn (int $number) => $this->getJson(self::URL."?sort=subject&per_page=4&page={$number}")->assertOk();

        // The second person would not fit whole beside the first.
        $this->assertStringContainsString('sort=subject', (string) $page(1)->json('links.next'));
        $page(1)->assertJsonPath('data.*.id', $mostIds)
            ->assertJsonPath('meta.total', 7)
            ->assertJsonPath('meta.last_page', 2);
        $page(2)->assertJsonPath('data.*.id', [...$someIds, ...$noneIds])
            ->assertJsonPath('links.next', null);
        $page(3)->assertJsonPath('data', []);
    }

    public function test_a_person_with_more_flags_than_a_page_is_split(): void
    {
        $many = User::factory()->rep()->create();
        $few = User::factory()->rep()->create();
        $ids = array_map(fn (int $day): int => $this->flag(['subject_user_id' => $many->id, 'created_at' => "2027-03-0{$day} 09:00:00"])->id, range(5, 1));
        $last = $this->flag(['subject_user_id' => $few->id]);
        $page = fn (int $number): array => $this->getJson(self::URL."?sort=subject&per_page=2&page={$number}")->assertOk()->json('data.*.id');

        // The rest of them leaves room for the next person.
        $this->assertSame([[$ids[0], $ids[1]], [$ids[2], $ids[3]], [$ids[4], $last->id], []], array_map($page, range(1, 4)));
    }

    public function test_the_people_flagged_are_summed_up(): void
    {
        $other = User::factory()->rep()->create(['name' => 'ليلى']);
        $this->flag(['due_at' => '2027-03-14 09:00:00']);
        $this->flag(['due_at' => '2027-03-12 09:00:00', 'type' => FlagType::OutOfRange]);
        $this->flag(['status' => FlagStatus::Cleared, 'closed_at' => now(), 'due_at' => null]);
        $this->flag(['subject_user_id' => $other->id, 'status' => FlagStatus::Confirmed, 'closed_at' => now(), 'due_at' => null]);
        $rep = ['id' => $this->rep->id, 'name' => 'سامر'];
        $row = fn (array $user, int $open, int $total, ?string $due): array => ['user' => $user, 'open_count' => $open, 'total_count' => $total, 'nearest_due_at' => $due];

        $this->getJson(self::URL.'/subjects')->assertOk()->assertExactJson(['data' => [
            $row($rep, 2, 3, '2027-03-12T09:00:00Z'),
            $row(['id' => $other->id, 'name' => 'ليلى'], 0, 1, null),
        ]]);
        // The open ones are told whatever the status.
        $this->getJson(self::URL.'/subjects?status=CLEARED')->assertOk()->assertExactJson(['data' => [$row($rep, 2, 1, '2027-03-12T09:00:00Z')]]);
        $this->getJson(self::URL.'/subjects?type=MOCK_LOCATION&status=OPEN')->assertOk()->assertExactJson(['data' => [$row($rep, 1, 1, '2027-03-14T09:00:00Z')]]);
    }

    /**
     * On the representative, about a visit, unless told otherwise.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function flag(array $attributes = []): Flag
    {
        return Flag::factory()->create(['subject_user_id' => $this->rep->id, ...$attributes]);
    }

    /**
     * @return array<string, Flag> By the kind of record.
     */
    private function oneOfEachKind(): array
    {
        $point = VisitPoint::factory()->create(['name' => 'الأمل']);
        $about = fn (FlagRefType $refType, int $refId, array $attributes = []): Flag => $this->flag(['ref_type' => $refType, 'ref_id' => $refId, ...$attributes]);

        return [
            'visit' => $about(FlagRefType::Visit, Visit::factory()->create(['rep_id' => $this->rep->id, 'visit_point_id' => $point->id, 'started_at' => now()])->id),
            'attendance_session' => $about(FlagRefType::AttendanceSession, AttendanceSession::factory()->create(['rep_id' => $this->rep->id, 'work_date' => now()->toDateString(), 'started_at' => now()])->id),
            'visit_point' => $about(FlagRefType::VisitPoint, $point->id, ['type' => FlagType::NewVisitPoint]),
            'stock_discrepancy' => $about(FlagRefType::StockDiscrepancy, StockDiscrepancy::factory()->create([
                'location_id' => $this->store->id,
                'batch_id' => ($batch = $this->batch('serum', now()->addYear()->toDateString()))->id,
                'item_id' => $batch->item_id,
            ])->id, ['type' => FlagType::StockDiscrepancy]),
            'sync_batch' => $about(FlagRefType::SyncBatch, SyncBatch::factory()->create(['rep_id' => $this->rep->id, 'received_at' => now()])->id, ['type' => FlagType::ClockSkew]),
            'user' => $about(FlagRefType::User, $this->rep->id, ['type' => FlagType::Attendance, 'occurrence' => now()->subDay()->toDateString()]),
        ];
    }
}
