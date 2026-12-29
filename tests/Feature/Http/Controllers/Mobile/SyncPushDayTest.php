<?php

namespace Tests\Feature\Http\Controllers\Mobile;

use App\Enums\CloseSource;
use App\Enums\IntelType;
use App\Enums\VisitPointReviewState;
use App\Enums\VisitPointStatus;
use App\Models\AttendanceSession;
use App\Models\DailyReport;
use App\Models\DailyReportNote;
use App\Models\Flag;
use App\Models\MarketIntel;
use App\Models\User;
use App\Models\VisitPoint;
use Illuminate\Support\Facades\Auth;

/**
 * The records that stand on their own: the day and its report, points found in
 * the field, and what was learned about the market.
 */
class SyncPushDayTest extends SyncPushTestCase
{
    public function test_a_day_begins_on_the_date_of_damascus(): void
    {
        // Late on Wednesday in UTC is already Thursday in Damascus.
        $this->pushOne('attendance_starts', $this->start(['started_at' => '2027-03-10T22:30:00Z', 'planned_visits' => 0]));

        $session = AttendanceSession::query()->sole();
        $this->assertSame(['2027-03-11', 0, false], [$session->work_date, $session->planned_visits, $session->is_holiday]);
    }

    public function test_a_day_on_a_friday_is_a_holiday(): void
    {
        $this->pushOne('attendance_starts', $this->start(['started_at' => '2027-03-12T06:00:00Z']));

        $this->assertTrue(AttendanceSession::query()->sole()->is_holiday);
    }

    public function test_the_home_screen_shows_the_flags_of_the_day(): void
    {
        $this->pushOne('attendance_starts', $this->start(['location' => $this->location(mock: true)]));
        Auth::forgetGuards();

        $this->getJson('/api/v1/mobile/home')->assertOk()
            ->assertJsonPath('data.open_session.flags.0.type', 'MOCK_LOCATION')
            ->assertJsonPath('data.open_session.flags.0.status', 'OPEN')
            ->assertJsonPath('data.open_session.flags.0.ref.title', 'دوام سامر — 2027-03-10');
    }

    public function test_a_report_ends_the_open_day(): void
    {
        $session = $this->startedDay();

        $result = $this->pushOne('daily_reports', $this->report($session, ['end_location' => $this->location(33.52)]));

        $this->assertSame('CREATED', $result['status']);
        $day = AttendanceSession::query()->sole();
        $this->assertSame(['2027-03-10 08:30:00', CloseSource::Manual, 33.52], [$day->ended_at?->toDateTimeString(), $day->close_source, $day->end_lat]);
        $this->assertNotNull(DailyReport::query()->sole()->sync_batch_id);
    }

    public function test_a_late_report_leaves_the_time_the_system_closed_the_day(): void
    {
        $day = AttendanceSession::factory()->for($this->rep, 'rep')->closed(8, CloseSource::Auto)->create(['started_at' => '2027-03-09 06:00:00']);

        $this->assertSame('CREATED', $this->pushOne('daily_reports', $this->report($day->client_uuid))['status']);
        $this->assertSame(['2027-03-09 14:00:00', CloseSource::Auto], [$day->refresh()->ended_at?->toDateTimeString(), $day->close_source]);
    }

    public function test_a_day_takes_one_report(): void
    {
        $session = $this->startedDay();
        $first = $this->pushOne('daily_reports', $this->report($session));

        $second = $this->pushOne('daily_reports', $this->report($session));

        $this->assertSame(['DUPLICATE', $first['id']], [$second['status'], $second['id']]);
        $this->assertSame(1, DailyReport::query()->count());
    }

    public function test_a_report_without_a_day_of_the_representative_is_refused(): void
    {
        $theirs = AttendanceSession::factory()->create();

        $results = $this->pushed(['daily_reports' => [$this->report($theirs->client_uuid), $this->report($this->uuid())]]);

        $this->assertSame(['report_session_not_found', 'report_session_not_found'], array_column(array_column($results, 'error'), 'code'));
        $this->assertNull($theirs->refresh()->ended_at);
    }

    public function test_a_note_is_added_to_a_report_of_the_representative(): void
    {
        $session = $this->startedDay();
        $report = $this->report($session);
        $note = ['client_uuid' => $this->uuid(), 'report_client_uuid' => $report['client_uuid'], 'text' => 'تصحيح: الزيارة غدًا'];

        $results = $this->pushed(['daily_report_notes' => [$note], 'daily_reports' => [$report]]);

        $this->assertSame(['CREATED', 'CREATED'], array_column($results, 'status'));
        $this->assertSame([$this->rep->id, $results[0]['id']], array_values(DailyReportNote::query()->sole()->only(['user_id', 'daily_report_id'])));
        $this->assertSame('DUPLICATE', $this->pushOne('daily_report_notes', $note)['status']);
    }

    public function test_a_note_on_the_report_of_another_is_refused(): void
    {
        $theirs = DailyReport::factory()->create();

        $result = $this->pushOne('daily_report_notes', ['client_uuid' => $this->uuid(), 'report_client_uuid' => $theirs->client_uuid, 'text' => 'x']);

        $this->assertSame('REJECTED', $result['status']);
        $this->assertSame(0, DailyReportNote::query()->count());
    }

    public function test_a_point_found_in_the_field_is_usable_and_awaits_review(): void
    {
        $result = $this->pushOne('visit_points', $this->newPoint('صيدلية الأمل', ['phone' => '+963944000111', 'address' => 'المزة']));

        $this->assertSame(['CREATED', ['NEW_VISIT_POINT']], [$result['status'], $result['flags']]);
        $point = VisitPoint::query()->sole();
        $this->assertSame([VisitPointStatus::Active, VisitPointReviewState::PendingReview, $this->rep->id], [$point->status, $point->review_state, $point->created_by]);
        $this->assertSame('2027-03-10 06:30:00', $point->created_at->toDateTimeString());
    }

    public function test_a_point_with_nearly_the_name_of_one_close_by_is_flagged(): void
    {
        $known = $this->point(['name' => 'صيدلية الشفاء']);

        $result = $this->pushOne('visit_points', $this->newPoint('الشفاء', ['duplicate_acknowledged_ids' => [$known->id]]));

        $this->assertSame(['NEW_VISIT_POINT', 'DUPLICATE_POINT'], $result['flags']);
        $flag = Flag::query()->where('type', 'DUPLICATE_POINT')->sole();
        $this->assertSame([$known->id, 0], [$flag->details['other_point_id'], $flag->details['distance_m']]);
        // The list of points names the flag that waits.
        $this->assertSame($flag->id, VisitPoint::query()->withDetails($this->rep)->findOrFail($result['id'])->flag_id);
    }

    public function test_a_point_far_away_or_named_otherwise_is_no_duplicate(): void
    {
        $this->point(['name' => 'صيدلية الشفاء', 'lat' => 33.5238]);
        $this->point(['name' => 'عيادة النخيل']);

        $result = $this->pushOne('visit_points', $this->newPoint('صيدلية الشفاء'));

        $this->assertSame(['NEW_VISIT_POINT'], $result['flags']);
    }

    public function test_the_uuid_of_another_representatives_point_is_refused(): void
    {
        $theirs = $this->point(['client_uuid' => $this->uuid(), 'created_by' => User::factory()->rep()]);

        $result = $this->pushOne('visit_points', $this->newPoint('x', ['client_uuid' => $theirs->client_uuid]));

        $this->assertSame(['REJECTED', null], [$result['status'], $result['id']]);
    }

    public function test_market_information_is_kept_in_the_fields_of_its_type(): void
    {
        $record = [
            'client_uuid' => $this->uuid(), 'type' => IntelType::CompetitorPrice->value, 'reported_at' => '2027-03-10T07:00:00Z',
            'fields' => ['competitor_brand' => 'Acme', 'product_name' => 'Serum', 'price_syp' => 25000, 'unknown' => 'dropped'],
        ];

        $this->assertSame('CREATED', $this->pushOne('market_intel', $record)['status']);
        $this->assertSame('DUPLICATE', $this->pushOne('market_intel', $record)['status']);
        $this->assertSame(['competitor_brand' => 'Acme', 'price_syp' => 25000, 'product_name' => 'Serum'], collect(MarketIntel::query()->sole()->fields)->sortKeys()->all());
    }

    public function test_market_information_without_a_required_field_is_refused(): void
    {
        $result = $this->pushOne('market_intel', [
            'client_uuid' => $this->uuid(), 'type' => IntelType::CompetitorPrice->value, 'reported_at' => '2027-03-10T07:00:00Z',
            'fields' => ['competitor_brand' => 'Acme'],
        ]);

        $this->assertSame(['REJECTED', 'validation_failed'], [$result['status'], $result['error']['code']]);
        $this->assertSame(0, MarketIntel::query()->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function newPoint(string $name, array $overrides = []): array
    {
        return [
            'client_uuid' => $this->uuid(),
            'type_id' => $this->pointType->id,
            'name' => $name,
            'governorate_id' => $this->damascus->id,
            'location' => $this->location(),
            'created_at_device' => '2027-03-10T06:30:00Z',
            ...$overrides,
        ];
    }
}
