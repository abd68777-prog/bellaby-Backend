<?php

namespace Tests\Feature\Http\Controllers\Mobile;

use App\Enums\CloseSource;
use App\Enums\NotificationType;
use App\Enums\StockMovementKind;
use App\Enums\VisitVerification;
use App\Models\AttendanceSession;
use App\Models\DailyReport;
use App\Models\Holiday;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Visit;
use App\Models\WithdrawRequest;
use App\Notifications\UserNotification;
use Illuminate\Support\Facades\Auth;

class HomeControllerTest extends MobileTestCase
{
    private const string URL = '/api/v1/mobile/home';

    public function test_a_guest_receives_a_401_and_a_closed_account_a_403(): void
    {
        $this->rep->forceFill(['deactivated_at' => now()])->save();
        Auth::forgetGuards();
        $this->getJson(self::URL)->assertForbidden()->assertJsonPath('code', 'account_disabled');

        Auth::forgetGuards();
        $this->flushHeaders()->getJson(self::URL)->assertUnauthorized();
    }

    public function test_a_day_with_nothing_yet(): void
    {
        $this->getJson(self::URL)->assertOk()->assertExactJson(['data' => [
            'work_date' => '2027-03-10',
            'is_holiday' => false,
            'open_session' => null,
            'visits_today' => 0,
            'balance_summary' => [],
            'pending_transfers' => 0,
            'pending_withdraw_requests' => 0,
            'unread_notifications' => 0,
            'today_session' => null,
            'day_state' => 'NOT_STARTED',
            'today_report_submitted' => false,
            'unreported_session' => null,
        ]]);
    }

    public function test_it_counts_the_representatives_own_work(): void
    {
        $serum = $this->sample('serum');
        $later = $this->batch('serum', '2029-01-01', $serum->item);
        $flyer = $this->sample('flyer');
        $spent = $this->sample('spent');
        $this->receive($serum, $this->bag, 30);
        $this->receive($later, $this->bag, 5);
        $this->move($flyer, $this->bag, null, 3, StockMovementKind::VisitDistribution);
        $this->receive($spent, $this->bag, 4);
        $this->move($spent, $this->bag, null, 4, StockMovementKind::VisitDistribution);
        $this->receive($this->batch('milk'), $this->store, 99);

        // Damascus is three hours ahead: its today began at 21:00 UTC yesterday.
        Visit::factory()->for($this->rep, 'rep')->create(['started_at' => '2027-03-09 21:30:00']);
        Visit::factory()->for($this->rep, 'rep')->create(['started_at' => '2027-03-09 20:30:00']);
        Visit::factory()->for($this->rep, 'rep')->create(['verification_status' => VisitVerification::Rejected]);
        Visit::factory()->create();

        $this->transferTo($this->bag->id, 'IN_TRANSIT');
        $this->transferTo($this->bag->id, 'RECEIVED');
        $this->transferTo($this->store->id, 'IN_TRANSIT');
        WithdrawRequest::factory()->create(['rep_id' => $this->rep->id]);
        WithdrawRequest::factory()->create();
        $this->rep->notify(new UserNotification(NotificationType::WithdrawRequested, 'طلب سحب'));

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.visits_today', 1)
            ->assertJsonPath('data.balance_summary.0.item.name', 'flyer')
            ->assertJsonPath('data.balance_summary.0.quantity', -3)
            ->assertJsonPath('data.balance_summary.1.item.name', 'serum')
            ->assertJsonPath('data.balance_summary.1.quantity', 35)
            ->assertJsonCount(2, 'data.balance_summary')
            ->assertJsonPath('data.pending_transfers', 1)
            ->assertJsonPath('data.pending_withdraw_requests', 1)
            ->assertJsonPath('data.unread_notifications', 1);
    }

    public function test_an_open_day_is_shown_until_it_ends(): void
    {
        $session = AttendanceSession::factory()->for($this->rep, 'rep')->create(['started_at' => '2027-03-10 06:00:00']);
        AttendanceSession::factory()->create();

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.day_state', 'OPEN')
            ->assertJsonPath('data.open_session.id', $session->id)
            ->assertJsonPath('data.open_session.day_status', 'OPEN')
            ->assertJsonPath('data.open_session.duration_minutes', null)
            ->assertJsonPath('data.today_session', null);
    }

    public function test_an_ended_day_tells_whether_its_report_arrived(): void
    {
        $session = AttendanceSession::factory()->for($this->rep, 'rep')->closed(3)->create(['started_at' => '2027-03-10 05:00:00']);
        DailyReport::factory()->create(['attendance_session_id' => $session->id]);

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.day_state', 'ENDED')
            ->assertJsonPath('data.open_session', null)
            ->assertJsonPath('data.today_session.day_status', 'SHORT_DAY')
            ->assertJsonPath('data.today_session.duration_minutes', 180)
            ->assertJsonPath('data.today_session.is_full_day', false)
            ->assertJsonPath('data.today_session.report_submitted', true)
            ->assertJsonPath('data.today_report_submitted', true)
            ->assertJsonPath('data.unreported_session', null);
    }

    public function test_the_last_day_the_system_closed_without_a_report_is_offered(): void
    {
        AttendanceSession::factory()->for($this->rep, 'rep')->closed(10, CloseSource::Auto)->create(['started_at' => '2027-03-08 05:00:00']);
        $latest = AttendanceSession::factory()->for($this->rep, 'rep')->closed(10, CloseSource::Auto)->create(['started_at' => '2027-03-09 05:00:00']);
        AttendanceSession::factory()->for($this->rep, 'rep')->closed(8)->create(['started_at' => '2027-03-07 05:00:00']);

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.day_state', 'NOT_STARTED')
            ->assertJsonPath('data.unreported_session.id', $latest->id)
            ->assertJsonPath('data.unreported_session.day_status', 'AUTO_CLOSED');
    }

    public function test_a_friday_and_an_official_holiday_are_days_off(): void
    {
        Holiday::factory()->create(['date' => '2027-03-10']);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.day_state', 'HOLIDAY')->assertJsonPath('data.is_holiday', true);

        $this->travelTo('2027-03-12 09:00:00');
        $this->signInApp($this->device);
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.day_state', 'HOLIDAY')->assertJsonPath('data.work_date', '2027-03-12');
    }

    private function transferTo(int $locationId, string $status): void
    {
        Transfer::query()->create([
            'from_location_id' => $this->warehouse->id,
            'to_location_id' => $locationId,
            'status' => $status,
            'created_by' => User::factory()->create()->id,
            'created_at' => now(),
        ]);
    }
}
