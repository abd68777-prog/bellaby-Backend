<?php

namespace Tests\Feature\Http\Controllers\Mobile;

use App\Actions\Sync\SyncContext;
use App\Actions\Sync\SyncHandler;
use App\Actions\Sync\SyncOutcome;
use App\Actions\Sync\VisitPointSync;
use App\Enums\FlagType;
use App\Models\AttendanceSession;
use App\Models\Flag;
use App\Models\StockMovement;
use App\Models\SyncBatch;
use App\Models\Visit;
use App\Models\VisitPoint;
use App\Notifications\UserNotification;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use RuntimeException;

/**
 * The push as a whole. Each kind of record has its own tests beside this one.
 */
class SyncPushControllerTest extends SyncPushTestCase
{
    public function test_a_guest_receives_a_401(): void
    {
        Auth::forgetGuards();

        $this->flushHeaders()->postJson(self::URL)->assertUnauthorized();
    }

    public function test_a_body_without_the_clock_and_the_version_receives_a_422(): void
    {
        $this->postJson(self::URL)->assertUnprocessable()->assertJsonValidationErrors(['device_time_epoch_ms', 'app_version']);
    }

    public function test_a_record_without_a_client_uuid_receives_a_422(): void
    {
        $this->push(['attendance_starts' => [$this->start(['client_uuid' => 'first'])]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('attendance_starts.0.client_uuid');

        $this->assertSame(0, AttendanceSession::query()->count());
    }

    public function test_more_than_a_hundred_records_receive_a_413(): void
    {
        $starts = array_map(fn (): array => $this->start(), range(1, 101));

        $this->push(['attendance_starts' => $starts])
            ->assertStatus(Response::HTTP_REQUEST_ENTITY_TOO_LARGE)
            ->assertJsonPath('code', 'batch_too_large');

        $this->assertSame(0, AttendanceSession::query()->count());
    }

    public function test_an_empty_push_is_answered_and_marks_when_the_phone_synced(): void
    {
        $this->push()->assertOk()
            ->assertJsonPath('server_time', '2027-03-10T09:00:00Z')
            ->assertJsonPath('clock_skew_detected', false)
            ->assertJsonPath('clock_skew_minutes', null)
            ->assertJsonPath('results', []);

        $this->assertSame('2027-03-10 09:00:00', $this->device->refresh()->last_sync_at?->toDateTimeString());
    }

    public function test_a_whole_day_is_taken_in_one_push(): void
    {
        $serum = $this->sample('serum');
        $this->receive($serum, $this->bag, 10);
        $start = $this->start();
        $point = [
            'client_uuid' => $this->uuid(), 'type_id' => $this->pointType->id, 'name' => 'عيادة الدكتور سليم',
            'governorate_id' => $this->damascus->id, 'location' => $this->location(), 'created_at_device' => '2027-03-10T06:30:00Z',
        ];
        $visit = $this->visit($start['client_uuid'], $point['client_uuid'], [
            'ended_at' => '2027-03-10T07:20:00Z',
            'samples' => [['item_id' => $serum->item_id, 'batch_id' => $serum->id, 'quantity' => 3]],
        ]);

        // Listed in reverse: the server takes them in its own order.
        $results = $this->pushed([
            'daily_reports' => [$this->report($start['client_uuid'])],
            'visits' => [$visit],
            'attendance_starts' => [$start],
            'visit_points' => [$point],
        ]);

        $this->assertSame(['visit_point', 'attendance_start', 'visit', 'daily_report'], array_column($results, 'entity'));
        $this->assertSame(array_fill(0, 4, 'CREATED'), array_column($results, 'status'));
        $this->assertSame(['NEW_VISIT_POINT'], $results[0]['flags']);
        $this->assertSame(7, $this->inBag($serum));
        $this->assertNotNull(AttendanceSession::query()->sole()->ended_at);
    }

    public function test_the_same_push_sent_again_changes_nothing(): void
    {
        $serum = $this->sample('serum');
        $this->receive($serum, $this->bag, 1);
        $start = $this->start(['location' => $this->location(mock: true)]);
        $records = [
            'attendance_starts' => [$start],
            'visits' => [$this->visit($start['client_uuid'], $this->point(), [
                'ended_at' => '2027-03-10T07:20:00Z',
                'samples' => [['item_id' => $serum->item_id, 'batch_id' => $serum->id, 'quantity' => 3]],
            ])],
            'daily_reports' => [$this->report($start['client_uuid'])],
        ];
        $first = $this->pushed($records);
        $counts = fn (): array => [StockMovement::query()->count(), Flag::query()->count(), Visit::query()->count()];
        $before = $counts();
        Notification::fake();

        $again = $this->pushed($records);

        $this->assertSame(['DUPLICATE', 'DUPLICATE', 'DUPLICATE'], array_column($again, 'status'));
        $this->assertSame(array_column($first, 'id'), array_column($again, 'id'));
        $this->assertSame($before, $counts());
        Notification::assertNothingSent();
    }

    public function test_a_refused_record_undoes_nothing_of_the_others(): void
    {
        $results = $this->pushed(['attendance_starts' => [$this->start(['planned_visits' => -1]), $this->start()]]);

        $this->assertSame(['REJECTED', 'CREATED'], array_column($results, 'status'));
        $this->assertSame('validation_failed', $results[0]['error']['code']);
        $this->assertNull($results[0]['id']);
        $this->assertSame(1, AttendanceSession::query()->count());
    }

    public function test_a_record_that_fails_unexpectedly_is_left_out_with_what_relies_on_it(): void
    {
        Exceptions::fake();
        $this->app->bind(VisitPointSync::class, fn (): SyncHandler => new class implements SyncHandler
        {
            public function references(array $record): array
            {
                return [];
            }

            public function handle(SyncContext $context, array $record): SyncOutcome
            {
                throw new RuntimeException('The database went away.');
            }
        });
        $start = $this->start();
        $point = ['client_uuid' => $this->uuid()];

        $results = $this->pushed([
            'visit_points' => [$point],
            'attendance_starts' => [$start],
            'visits' => [$this->visit($start['client_uuid'], $point['client_uuid'])],
        ]);

        $this->assertSame(['attendance_start'], array_column($results, 'entity'));
        $this->assertSame([0, 0], [Visit::query()->count(), VisitPoint::query()->count()]);
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_a_clock_that_is_off_flags_the_push_once(): void
    {
        $records = ['attendance_starts' => [$this->start()]];

        $response = $this->push($records, clockAheadMinutes: 10)->assertOk()
            ->assertJsonPath('clock_skew_detected', true)
            ->assertJsonPath('clock_skew_minutes', 10)
            ->assertJsonPath('results.0.flags', ['CLOCK_SKEW']);
        $this->push($records, clockAheadMinutes: 10)->assertOk()->assertJsonPath('results.0.status', 'DUPLICATE');

        $flag = Flag::query()->sole();
        $this->assertSame([FlagType::ClockSkew, $this->rep->id], [$flag->type, $flag->subject_user_id]);
        $this->assertSame(10, $flag->details['skew_minutes']);
        $this->assertSame(SyncBatch::query()->orderBy('id')->value('id'), $flag->ref_id);
        $this->assertNotNull($response->json('results.0.id'));
    }

    public function test_a_clock_within_the_allowed_difference_is_not_flagged(): void
    {
        $this->push(['attendance_starts' => [$this->start()]], clockAheadMinutes: -4)->assertOk()
            ->assertJsonPath('clock_skew_detected', false)
            ->assertJsonPath('results.0.flags', []);
    }

    public function test_monitoring_is_told_of_a_new_flag(): void
    {
        $monitor = $this->monitor();
        Notification::fake();

        $this->pushed(['attendance_starts' => [$this->start(['location' => $this->location(mock: true)])]]);

        Notification::assertSentTo($monitor, UserNotification::class);
    }
}
