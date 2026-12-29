<?php

namespace Tests\Feature\Http\Controllers\Field;

use App\Enums\AuditAction;
use App\Enums\InterestLevel;
use App\Enums\ItemType;
use App\Enums\ListKey;
use App\Enums\NotificationType;
use App\Enums\SystemRole;
use App\Enums\VisitEndSource;
use App\Enums\VisitVerification;
use App\Models\AttendanceSession;
use App\Models\AuditLog;
use App\Models\DailyReport;
use App\Models\DailyReportNote;
use App\Models\Governorate;
use App\Models\Item;
use App\Models\ListEntry;
use App\Models\Region;
use App\Models\SyncBatch;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitItem;
use App\Models\VisitPoint;
use App\Notifications\UserNotification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Http\Controllers\Stock\StockTestCase;

/**
 * Today is Wednesday 2027-03-10. Friday the 5th was off.
 */
class DailyReportControllerTest extends StockTestCase
{
    private const string URL = '/api/v1/daily-reports';

    private Governorate $aleppo;

    private Governorate $homs;

    private User $supervisor;

    private User $stranger;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $north = Region::factory()->create(['name' => 'الشمالية']);
        $middle = Region::factory()->create(['name' => 'الوسطى']);
        $this->aleppo = Governorate::factory()->create(['name' => 'حلب', 'region_id' => $north->id]);
        $this->homs = Governorate::factory()->create(['name' => 'حمص', 'region_id' => $middle->id]);
        $this->rep->governorates()->attach($this->aleppo);
        $this->stranger = User::factory()->rep()->create();
        $this->stranger->governorates()->attach($this->homs);
        $this->supervisor = User::factory()->withRole(SystemRole::Supervisor)->create();
        $this->supervisor->governorates()->attach($this->aleppo);
        $this->signIn($this->supervisor);
    }

    public function test_a_guest_receives_a_401(): void
    {
        Auth::forgetGuards();

        $this->getJson(self::URL)->assertUnauthorized();
        $this->getJson(self::URL.'/1')->assertUnauthorized();
        $this->postJson(self::URL.'/1/rating')->assertUnauthorized();
        $this->postJson(self::URL.'/1/notes')->assertUnauthorized();
    }

    public function test_each_route_receives_a_403_without_its_permission(): void
    {
        $report = $this->report($this->rep, '2027-03-09');
        $this->signIn($this->logistics);

        $this->getJson(self::URL)->assertForbidden();
        $this->getJson(self::URL."/{$report->id}")->assertForbidden();
        $this->postJson(self::URL."/{$report->id}/rating")->assertForbidden();
        $this->postJson(self::URL."/{$report->id}/notes")->assertForbidden();

        // Reading them is neither rating nor adding to them.
        $this->signIn(User::factory()->withRole(SystemRole::ScientificManager)->create());
        $this->postJson(self::URL."/{$report->id}/rating", ['score' => '80'])->assertForbidden();
        $this->postJson(self::URL."/{$report->id}/notes", ['text' => 'x'])->assertForbidden();
    }

    public function test_reports_outside_the_scope_receive_a_404(): void
    {
        $report = $this->report($this->stranger, '2027-03-09');

        $this->getJson(self::URL."/{$report->id}")->assertNotFound();
        $this->postJson(self::URL."/{$report->id}/rating", ['score' => '80'])->assertNotFound();
        $this->postJson(self::URL."/{$report->id}/notes", ['text' => 'x'])->assertNotFound();

        $this->signIn($this->rep);
        $this->getJson(self::URL."/{$report->id}")->assertNotFound();
        $this->postJson(self::URL."/{$report->id}/notes", ['text' => 'x'])->assertNotFound();
    }

    public function test_each_sees_the_reports_of_their_scope(): void
    {
        $mine = $this->report($this->rep, '2027-03-09');
        $theirs = $this->report($this->stranger, '2027-03-08');

        $this->assertSame([$mine->id], $this->ids());

        $this->signIn($this->rep);
        $this->assertSame([$mine->id], $this->ids());

        $this->signIn(User::factory()->withRole(SystemRole::ScientificManager)->create());
        $this->assertSame([$mine->id, $theirs->id], $this->ids());
    }

    public function test_those_waiting_for_a_rating_come_first_for_who_rates(): void
    {
        $waiting = $this->report($this->rep, '2027-03-09');
        $rated = $this->report($this->rep, '2027-03-08', $this->rated());
        $longer = $this->report($this->rep, '2027-03-07');

        $this->assertSame([$longer->id, $waiting->id, $rated->id], $this->ids());
        $this->assertSame([$waiting->id, $rated->id, $longer->id], $this->ids('?sort=-work_date'));

        $this->signIn(User::factory()->withRole(SystemRole::Monitoring)->create());
        $this->assertSame([$waiting->id, $rated->id, $longer->id], $this->ids());
    }

    public function test_the_list_is_filtered(): void
    {
        $mine = $this->report($this->rep, '2027-03-09');
        $rated = $this->report($this->stranger, '2027-03-08', $this->rated());
        $this->signIn(User::factory()->withRole(SystemRole::Executive)->create());

        $this->assertSame([$rated->id], $this->ids('?rated=true'));
        $this->assertSame([$mine->id], $this->ids('?rated=false'));
        $this->assertSame([$rated->id], $this->ids("?rep_id={$this->stranger->id}"));
        $this->assertSame([$mine->id], $this->ids('?from=2027-03-09&to=2027-03-09'));
        $this->getJson(self::URL.'?rated=maybe&sort=top_result')->assertUnprocessable()->assertJsonValidationErrors(['rated', 'sort']);
    }

    public function test_a_report_is_shown_with_what_its_day_added_up_to(): void
    {
        $report = $this->report($this->rep, '2027-03-09');
        $reason = ListEntry::factory()->create(['list_key' => ListKey::NotMetReasons, 'name' => 'مشغول']);
        $inHoms = VisitPoint::factory()->create(['governorate_id' => $this->homs->id]);
        $met = $this->visit($report, ['visit_point_id' => $inHoms->id, 'interest_level' => InterestLevel::High]);
        $this->handOut($met, ItemType::Sample, 3);
        $this->handOut($met, ItemType::Promo, 2);
        $this->visit($report, ['visit_point_id' => $inHoms->id, 'met' => false, 'not_met_reason_id' => $reason->id]);
        $this->visit($report, ['visit_point_id' => $inHoms->id, 'interest_level' => InterestLevel::Medium]);
        // The server ended it: nothing left the bag.
        $forgotten = $this->visit($report, ['visit_point_id' => $inHoms->id, 'interest_level' => InterestLevel::Low, 'end_source' => VisitEndSource::AutoServer]);
        $this->handOut($forgotten, ItemType::Sample, 5);
        // Rejected before the report arrived, and after.
        $never = $this->visit($report, ['verification_status' => VisitVerification::Rejected, 'decided_at' => '2027-03-09 13:00:00']);
        $later = $this->visit($report, ['visit_point_id' => $inHoms->id, 'verification_status' => VisitVerification::Rejected, 'decided_at' => '2027-03-10 08:00:00']);

        $response = $this->getJson(self::URL."/{$report->id}")
            ->assertOk()
            ->assertJsonPath('data.work_date', '2027-03-09')
            ->assertJsonPath('data.session_id', $report->attendance_session_id)
            ->assertJsonPath('data.basics', ['governorate' => 'حمص', 'region' => 'الوسطى', 'planned_visits' => 5])
            ->assertJsonPath('data.summary', [
                'visits_total' => 5,
                'met' => 4,
                'not_met' => 1,
                'not_met_reasons' => [['reason' => 'مشغول', 'count' => 1]],
                'samples_distributed' => 3,
                'promo_distributed' => 2,
                'sales_opportunities' => 2,
            ])
            ->assertJsonPath('data.on_time', true)
            ->assertJsonPath('data.rating', null)
            ->assertJsonPath('data.notes', []);

        // Every visit of the day is listed, with where it stands.
        $this->assertCount(6, $response->json('data.visits'));
        $this->assertContains($never->id, $response->json('data.visits.*.id'));
        $this->assertContains($later->id, $response->json('data.visits.*.id'));
    }

    public function test_a_day_without_visits_is_of_the_representatives_governorates(): void
    {
        $report = $this->report($this->rep, '2027-03-09');

        $this->getJson(self::URL."/{$report->id}")
            ->assertOk()
            ->assertJsonPath('data.basics.governorate', 'حلب')
            ->assertJsonPath('data.basics.region', 'الشمالية')
            ->assertJsonPath('data.summary.visits_total', 0)
            ->assertJsonPath('data.summary.not_met_reasons', []);
    }

    public function test_a_report_is_on_time_until_midnight_by_a_clock_set_right(): void
    {
        // 01:00 the next day in Damascus.
        $late = $this->report($this->rep, '2027-03-08', ['submitted_at_device' => '2027-03-08 22:00:00']);
        // The same moment from a phone three hours ahead: it was 22:00.
        $ahead = $this->report($this->rep, '2027-03-09', [
            'submitted_at_device' => '2027-03-09 22:00:00',
            'sync_batch_id' => SyncBatch::factory()->create(['rep_id' => $this->rep->id, 'skew_minutes' => 180])->id,
        ]);

        $this->getJson(self::URL."/{$late->id}")->assertOk()->assertJsonPath('data.on_time', false);
        $this->getJson(self::URL."/{$ahead->id}")->assertOk()->assertJsonPath('data.on_time', true);
    }

    public function test_rating_a_report_locks_it_and_tells_the_representative(): void
    {
        $report = $this->report($this->rep, '2027-03-09');

        $this->withoutContractFields('data.visits')->postJson(self::URL."/{$report->id}/rating", ['score' => '80', 'comment' => 'جيد'])
            ->assertOk()
            ->assertJsonPath('data.rating.score', '80')
            ->assertJsonPath('data.rating.comment', 'جيد')
            ->assertJsonPath('data.rating.rated_by.id', $this->supervisor->id)
            ->assertJsonPath('data.rating.within_24_work_hours', true)
            ->assertJsonPath('data.rating_due_at', null);

        $this->assertSame('80', AuditLog::query()->where('action', AuditAction::DailyReportRate)->sole()->after['rating_score']);
        Notification::assertSentTo($this->rep, UserNotification::class, fn (UserNotification $sent): bool => $sent->type === NotificationType::DailyReportRated && $sent->refId === $report->id);

        $this->postJson(self::URL."/{$report->id}/rating", ['score' => '20'])
            ->assertConflict()
            ->assertJsonPath('code', 'rating_locked')
            ->assertJsonPath('rating.score', '80')
            ->assertJsonPath('rating.rated_by.id', $this->supervisor->id);
        $this->assertSame('80', $report->refresh()->rating_score?->value);
    }

    public function test_the_time_to_rate_skips_the_day_off(): void
    {
        // Thursday 15:00 in Damascus: nine hours then, and fifteen on Saturday.
        $report = $this->report($this->rep, '2027-03-04', ['received_at' => '2027-03-04 12:00:00']);

        $this->getJson(self::URL."/{$report->id}")->assertOk()->assertJsonPath('data.rating_due_at', '2027-03-06T12:00:00Z');

        $this->withoutContractFields('data.visits')->postJson(self::URL."/{$report->id}/rating", ['score' => '60'])
            ->assertOk()
            ->assertJsonPath('data.rating.comment', null)
            ->assertJsonPath('data.rating.within_24_work_hours', false);
    }

    public function test_the_rating_is_checked(): void
    {
        $report = $this->report($this->rep, '2027-03-09');

        $this->postJson(self::URL."/{$report->id}/rating", ['score' => '90', 'comment' => str_repeat('a', 1001)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['score', 'comment']);

        $this->assertNull($report->refresh()->rated_at);
    }

    public function test_the_supervisor_and_the_representative_add_notes(): void
    {
        $report = $this->report($this->rep, '2027-03-09', $this->rated());

        $this->withoutContractFields('data.visits')->postJson(self::URL."/{$report->id}/notes", ['text' => 'تابع العيادة'])
            ->assertCreated()
            ->assertJsonPath('data.notes.0.author.id', $this->supervisor->id)
            ->assertJsonPath('data.notes.0.text', 'تابع العيادة');

        $this->signIn($this->rep);
        $this->withoutContractFields('data.visits')->postJson(self::URL."/{$report->id}/notes", ['text' => 'تمام'])
            ->assertCreated()
            ->assertJsonPath('data.notes.*.text', ['تابع العيادة', 'تمام']);

        $this->assertSame(2, DailyReportNote::query()->count());
        $this->assertSame(2, AuditLog::query()->where('action', AuditAction::DailyReportAddNote)->count());
        $this->postJson(self::URL."/{$report->id}/notes", ['text' => str_repeat('a', 2001)])->assertUnprocessable()->assertJsonValidationErrors(['text']);
    }

    public function test_the_list_asks_the_same_queries_however_long_it_is(): void
    {
        $add = function (string $date): void {
            $report = $this->report($this->rep, $date, $this->rated());
            $visit = $this->visit($report);
            $this->handOut($visit, ItemType::Sample, 1);
            DailyReportNote::factory()->create(['daily_report_id' => $report->id]);
        };
        $count = function (): int {
            $this->signIn($this->supervisor->fresh());
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->withoutContractFields('data.*.visits')->getJson(self::URL)->assertOk();

            return count(DB::getQueryLog());
        };
        $add('2027-03-07');
        // The first call also fills the permissions cache.
        $count();
        $one = $count();
        $add('2027-03-08');
        $add('2027-03-09');

        $this->assertSame($one, $count());
    }

    /**
     * @return list<int>
     */
    private function ids(string $query = ''): array
    {
        return array_column($this->withoutContractFields('data.*.visits')->getJson(self::URL.$query)->assertOk()->json('data'), 'id');
    }

    /**
     * A day from 09:00 to 17:00 in Damascus, reported at its end.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function report(User $rep, string $date, array $attributes = []): DailyReport
    {
        $session = AttendanceSession::factory()->closed()->create(['rep_id' => $rep->id, 'started_at' => "{$date} 06:00:00"]);

        return DailyReport::factory()->create([
            'attendance_session_id' => $session->id,
            'submitted_at_device' => "{$date} 14:00:00",
            'received_at' => "{$date} 14:00:00",
            ...$attributes,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function rated(): array
    {
        return ['rating_score' => '80', 'rated_by' => $this->supervisor->id, 'rated_at' => '2027-03-10 08:00:00', 'rated_within_work_hours' => true];
    }

    /**
     * A visit of the report's day that ended.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function visit(DailyReport $report, array $attributes = []): Visit
    {
        return Visit::factory()->create([
            'rep_id' => $report->session->rep_id,
            'attendance_session_id' => $report->attendance_session_id,
            'visit_point_id' => VisitPoint::factory()->state(['governorate_id' => $this->aleppo->id]),
            'started_at' => "{$report->session->work_date} 08:00:00",
            'ended_at' => "{$report->session->work_date} 08:20:00",
            'end_source' => VisitEndSource::Manual,
            ...$attributes,
        ]);
    }

    private function handOut(Visit $visit, ItemType $type, int $quantity): void
    {
        $batch = $this->batch(fake()->unique()->word(), item: Item::factory()->create(['type' => $type]));

        VisitItem::factory()->create(['visit_id' => $visit->id, 'batch_id' => $batch->id, 'quantity' => $quantity]);
    }
}
