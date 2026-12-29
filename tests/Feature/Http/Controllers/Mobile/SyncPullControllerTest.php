<?php

namespace Tests\Feature\Http\Controllers\Mobile;

use App\Actions\SaveAgent;
use App\Actions\SaveCustomer;
use App\Actions\SaveUser;
use App\Enums\BatchStatus;
use App\Enums\ListKey;
use App\Enums\TransferStatus;
use App\Enums\VisitPointStatus;
use App\Enums\VisitVerification;
use App\Enums\WithdrawStatus;
use App\Models\AttendanceSession;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\DailyReport;
use App\Models\DailyReportNote;
use App\Models\Governorate;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\ListEntry;
use App\Models\Role;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitPoint;
use App\Models\WithdrawRequest;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;

/**
 * The representative works in Damascus, not in Aleppo.
 */
class SyncPullControllerTest extends MobileTestCase
{
    private const string URL = '/api/v1/mobile/sync/pull';

    private Governorate $damascus;

    private Governorate $aleppo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->damascus = Governorate::factory()->create();
        $this->aleppo = Governorate::factory()->create();
        $this->rep->governorates()->attach($this->damascus);
        // One point is read from a list, which names who else visited none.
        $this->withoutContractFields('data.visit_points.*.reps');
    }

    public function test_a_guest_receives_a_401(): void
    {
        Auth::forgetGuards();

        $this->flushHeaders()->getJson(self::URL)->assertUnauthorized();
    }

    public function test_a_since_that_is_no_time_receives_a_422(): void
    {
        $this->getJson(self::URL.'?since=yesterdayish')->assertUnprocessable()->assertJsonValidationErrors('since');
    }

    public function test_a_first_pull_brings_everything_the_phone_works_with(): void
    {
        $serum = $this->sample('serum');
        $suspended = $this->sample('old');
        $suspended->forceFill(['status' => BatchStatus::Suspended])->save();
        $this->receive($serum, $this->bag, 30);
        Role::findByName('rep')->update(['job_description' => 'زيارة الأطباء']);
        $purpose = ListEntry::factory()->create(['list_key' => ListKey::VisitPurposes, 'name' => 'تعريف']);
        $outcome = ListEntry::factory()->create(['list_key' => ListKey::VisitOutcomes]);
        Holiday::factory()->create(['date' => '2027-03-21']);
        $point = $this->point(['name' => 'صيدلية الشفاء']);
        Customer::factory()->create(['visit_point_id' => $point->id, 'governorate_id' => $this->damascus->id, 'name' => 'الشفاء']);
        $visit = Visit::factory()->for($this->rep, 'rep')->create([
            'visit_point_id' => $point->id,
            'started_at' => '2027-03-10 07:00:00',
            'ended_at' => '2027-03-10 07:20:00',
            'purpose_id' => $purpose->id,
            'outcome_id' => $outcome->id,
            'follow_up_date' => '2027-03-10',
        ]);
        $later = Visit::factory()->for($this->rep, 'rep')->create(['visit_point_id' => $point->id, 'follow_up_date' => '2027-03-15', 'purpose_id' => $purpose->id]);
        $transfer = $this->transfer($serum, 6);
        $withdraw = WithdrawRequest::factory()->create(['rep_id' => $this->rep->id, 'to_location_id' => $this->warehouse->id]);
        $withdraw->lines()->create(['batch_id' => $serum->id, 'requested_quantity' => 2]);
        $leave = Leave::factory()->create(['user_id' => $this->rep->id]);
        $session = AttendanceSession::factory()->for($this->rep, 'rep')->create(['started_at' => '2027-03-10 06:00:00']);

        $this->pull()->assertOk()
            ->assertJsonPath('server_time', '2027-03-10T09:00:00Z')
            ->assertJsonPath('full', true)
            ->assertJsonPath('data.me.id', $this->rep->id)
            ->assertJsonPath('data.me.governorates.0.id', $this->damascus->id)
            ->assertJsonPath('data.settings.visit_range_m', 200)
            ->assertJsonPath('data.settings.min_app_version', '0.0.0')
            ->assertJsonPath('data.lookups.visit_outcomes.0.id', $outcome->id)
            ->assertJsonPath('data.holidays.0.date', '2027-03-21')
            ->assertJsonPath('data.items.0.name', 'old')
            ->assertJsonPath('data.balance.0.quantity', 30)
            ->assertJsonPath('data.balance.0.distributed_this_month', 0)
            ->assertJsonPath('data.suspended_batch_ids', [$suspended->id])
            ->assertJsonPath('data.visit_points.0.name', 'صيدلية الشفاء')
            ->assertJsonPath('data.visit_points.0.visits_count', 2)
            ->assertJsonPath('data.customer_names.0.name', 'الشفاء')
            ->assertJsonPath('data.pending_transfers.0.id', $transfer->id)
            ->assertJsonPath('data.pending_withdraw_requests.0.id', $withdraw->id)
            ->assertJsonPath('data.leaves.0.id', $leave->id)
            ->assertJsonPath('data.open_session.id', $session->id)
            ->assertJsonPath('data.day_state', 'OPEN')
            ->assertJsonPath('data.tasks', [])
            ->assertJsonPath('data.daily_reports', [])
            ->assertJsonPath('data.follow_ups_today', [['visit_point_id' => $point->id, 'name' => 'صيدلية الشفاء']])
            ->assertJsonPath('data.follow_ups.1.from_visit_id', $later->id)
            ->assertJsonPath('data.follow_ups.1.follow_up_date', '2027-03-15')
            ->assertJsonPath('data.my_visits.1.id', $visit->id)
            ->assertJsonPath('data.my_visits.1.duration_minutes', 20)
            ->assertJsonPath('data.my_visits.1.purpose.name', 'تعريف')
            ->assertJsonPath('data.job_description', 'زيارة الأطباء')
            ->assertJsonPath('deleted', ['visit_points' => [], 'items' => [], 'transfers' => [], 'withdraw_requests' => [], 'tasks' => []]);
    }

    public function test_the_latest_daily_reports_come_with_their_notes(): void
    {
        $session = AttendanceSession::factory()->closed()->create(['rep_id' => $this->rep->id]);
        $report = DailyReport::factory()->create(['attendance_session_id' => $session->id]);
        DailyReportNote::factory()->create(['daily_report_id' => $report->id, 'user_id' => $this->rep->id, 'text' => 'تمام']);
        DailyReport::factory()->create();

        // Whole every time, whatever changed since the last pull.
        $this->withoutContractFields('data.visit_points.*.reps', 'data.daily_reports.*.visits')
            ->getJson(self::URL.'?since='.now()->addHour()->toIso8601ZuluString())
            ->assertOk()
            ->assertJsonPath('data.daily_reports.*.client_uuid', [$report->client_uuid])
            ->assertJsonPath('data.daily_reports.0.notes.0.text', 'تمام');
    }

    public function test_nothing_of_another_representative_or_governorate_is_sent(): void
    {
        $other = User::factory()->rep()->create();
        $serum = $this->sample('serum');
        $this->receive($serum, $other->stockLocation()->sole(), 30);
        $far = $this->point(['governorate_id' => $this->aleppo->id]);
        Customer::factory()->create(['governorate_id' => $this->aleppo->id]);
        Visit::factory()->for($other, 'rep')->create(['visit_point_id' => $this->point()->id, 'follow_up_date' => '2027-03-10']);
        // Theirs, at a point they see no longer.
        Visit::factory()->for($this->rep, 'rep')->create(['visit_point_id' => $far->id, 'follow_up_date' => '2027-03-10', 'started_at' => '2026-11-01 07:00:00']);
        WithdrawRequest::factory()->create(['rep_id' => $other->id]);
        Leave::factory()->create(['user_id' => $other->id]);
        AttendanceSession::factory()->for($other, 'rep')->create();
        $this->transfer($serum, 6, $other->stockLocation()->sole()->id);

        $this->pull()->assertOk()
            ->assertJsonCount(1, 'data.visit_points')
            ->assertJsonPath('data.balance', [])
            ->assertJsonPath('data.customer_names', [])
            ->assertJsonPath('data.follow_ups', [])
            ->assertJsonPath('data.follow_ups_today', [])
            ->assertJsonPath('data.my_visits', [])
            ->assertJsonPath('data.pending_transfers', [])
            ->assertJsonPath('data.pending_withdraw_requests', [])
            ->assertJsonPath('data.leaves', [])
            ->assertJsonPath('data.open_session', null);
    }

    public function test_a_rejected_visit_is_listed_but_keeps_no_appointment(): void
    {
        $visit = Visit::factory()->for($this->rep, 'rep')->create([
            'visit_point_id' => $this->point()->id,
            'follow_up_date' => '2027-03-11',
            'verification_status' => VisitVerification::Rejected,
        ]);

        $this->pull()->assertOk()
            ->assertJsonPath('data.my_visits.0.id', $visit->id)
            ->assertJsonPath('data.my_visits.0.verification_status', 'REJECTED')
            ->assertJsonPath('data.follow_ups', []);
    }

    public function test_a_later_pull_sends_only_the_points_that_changed(): void
    {
        $visited = $this->point();
        $renamed = $this->point();
        $bought = $this->point();
        $customer = Customer::factory()->create(['visit_point_id' => $bought->id]);
        $this->point();
        $since = $this->laterThanTheSetUp();

        Visit::factory()->create(['visit_point_id' => $visited->id]);
        $renamed->update(['name' => 'اسم جديد']);
        $customer->update(['name' => 'عميل جديد']);
        $new = $this->point();

        $this->pull($since)->assertOk()
            ->assertJsonPath('full', false)
            ->assertJsonPath('data.visit_points.*.id', [$visited->id, $renamed->id, $bought->id, $new->id])
            ->assertJsonPath('deleted.visit_points', []);
    }

    public function test_a_later_pull_names_what_the_phone_should_drop(): void
    {
        $serum = $this->sample('serum');
        $this->receive($serum, $this->bag, 30);
        $disabled = $this->point();
        $farEdited = $this->point(['governorate_id' => $this->aleppo->id]);
        $farDisabled = $this->point(['governorate_id' => $this->aleppo->id]);
        $received = $this->transfer($serum, 1);
        $withdraw = WithdrawRequest::factory()->create(['rep_id' => $this->rep->id]);
        $others = WithdrawRequest::factory()->create();
        $since = $this->laterThanTheSetUp();

        $disabled->update(['status' => VisitPointStatus::Disabled]);
        $farEdited->update(['name' => 'اسم جديد']);
        $farDisabled->update(['status' => VisitPointStatus::Disabled]);
        $serum->item->update(['is_active' => false]);
        $received->forceFill(['status' => TransferStatus::Received, 'received_at' => now()])->save();
        $withdraw->update(['status' => WithdrawStatus::Cancelled, 'cancelled_at' => now()]);
        $others->update(['status' => WithdrawStatus::Cancelled, 'cancelled_at' => now()]);

        $this->pull($since)->assertOk()
            ->assertJsonPath('deleted.visit_points', [$disabled->id])
            ->assertJsonPath('deleted.items', [$serum->item_id])
            ->assertJsonPath('deleted.transfers', [$received->id])
            ->assertJsonPath('deleted.withdraw_requests', [$withdraw->id])
            ->assertJsonPath('data.visit_points', [])
            ->assertJsonPath('data.items', [])
            ->assertJsonPath('data.pending_transfers', [])
            ->assertJsonPath('data.pending_withdraw_requests', []);
    }

    public function test_a_later_pull_sends_a_point_whose_shown_details_changed(): void
    {
        $unlinked = $this->point();
        $former = Customer::factory()->create(['visit_point_id' => $unlinked->id]);
        $served = $this->point();
        $agent = Customer::factory()->create(['visit_point_id' => $served->id])->agent;
        $typed = $this->point();
        $this->point();
        $since = $this->laterThanTheSetUp();

        app(SaveCustomer::class)->update($former, ['link_visit_point_id' => null]);
        app(SaveAgent::class)->update($agent, ['governorate_ids' => [$this->aleppo->id]]);
        $typed->type->update(['name' => 'نوع جديد']);

        $this->pull($since)->assertOk()
            ->assertJsonPath('data.visit_points.*.id', [$unlinked->id, $served->id, $typed->id])
            ->assertJsonPath('data.visit_points.0.customer', null);
    }

    public function test_new_governorates_send_everything_again(): void
    {
        $this->point();
        $far = $this->point(['governorate_id' => $this->aleppo->id]);
        $since = $this->laterThanTheSetUp();

        app(SaveUser::class)->handle($this->rep, ['governorate_ids' => [$this->aleppo->id]]);

        $this->pull($since)->assertOk()
            ->assertJsonPath('full', true)
            ->assertJsonPath('data.visit_points.*.id', [$far->id]);
    }

    public function test_the_same_governorates_saved_again_change_nothing(): void
    {
        $since = $this->laterThanTheSetUp();

        app(SaveUser::class)->handle($this->rep, ['governorate_ids' => [$this->damascus->id]]);

        $this->pull($since)->assertOk()->assertJsonPath('full', false);
    }

    /**
     * As the app asks: anew, so that nothing is left of an earlier request.
     *
     * @return TestResponse<Response>
     */
    private function pull(?string $since = null): TestResponse
    {
        Auth::forgetGuards();

        return $this->getJson(self::URL.($since === null ? '' : '?since='.urlencode($since)));
    }

    /**
     * Moves past what the test has made so far, further than the overlap.
     */
    private function laterThanTheSetUp(): string
    {
        $this->travel(1)->minutes();
        $since = now()->toIso8601ZuluString();
        $this->travel(1)->minutes();

        return $since;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function point(array $attributes = []): VisitPoint
    {
        return VisitPoint::factory()->create(['governorate_id' => $this->damascus->id, ...$attributes]);
    }

    private function transfer(Batch $batch, int $quantity, ?int $to = null): Transfer
    {
        $transfer = Transfer::query()->create([
            'from_location_id' => $this->warehouse->id,
            'to_location_id' => $to ?? $this->bag->id,
            'status' => TransferStatus::InTransit,
            'created_by' => $this->logistics->id,
            'created_at' => now(),
        ]);
        $transfer->lines()->create(['batch_id' => $batch->id, 'quantity' => $quantity]);

        return $transfer;
    }
}
