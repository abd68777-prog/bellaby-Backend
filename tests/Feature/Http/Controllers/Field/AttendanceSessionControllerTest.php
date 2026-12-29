<?php

namespace Tests\Feature\Http\Controllers\Field;

use App\Enums\CloseSource;
use App\Enums\LeaveStatus;
use App\Enums\SystemRole;
use App\Models\AttendanceSession;
use App\Models\Governorate;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Http\Controllers\Stock\StockTestCase;

/**
 * Today is Wednesday 2027-03-10. Friday the 5th was off.
 */
class AttendanceSessionControllerTest extends StockTestCase
{
    private const string URL = '/api/v1/attendance-sessions';

    private Governorate $aleppo;

    private User $monitoring;

    protected function setUp(): void
    {
        parent::setUp();

        $this->aleppo = Governorate::factory()->create();
        $this->rep->governorates()->attach($this->aleppo);
        $this->rep->forceFill(['created_at' => '2027-02-01 06:00:00'])->save();
        $this->monitoring = User::factory()->withRole(SystemRole::Monitoring)->create();
        $this->signIn($this->monitoring);
    }

    public function test_a_guest_receives_a_401(): void
    {
        Auth::forgetGuards();

        $this->getJson(self::URL)->assertUnauthorized();
    }

    public function test_it_receives_a_403_without_the_permission(): void
    {
        $this->signIn($this->logistics);

        $this->getJson(self::URL)->assertForbidden();
    }

    public function test_sessions_are_listed_by_day_and_then_by_name(): void
    {
        $ahmad = $this->otherRep('أحمد');
        $older = $this->day($this->rep, '2027-03-08');
        $second = $this->day($this->rep, '2027-03-09');
        $first = $this->day($ahmad, '2027-03-09');

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.*.id', [$first->id, $second->id, $older->id])
            ->assertJsonPath('data.1.row_type', 'SESSION')
            ->assertJsonPath('data.1.rep.name', 'سامر')
            ->assertJsonPath('data.1.work_date', '2027-03-09')
            ->assertJsonPath('data.1.day_status', 'FULL_DAY')
            ->assertJsonPath('data.1.report_submitted', false)
            ->assertJsonPath('meta.total', 3);
    }

    public function test_each_status_filter_finds_the_days_that_count_as_it(): void
    {
        $days = [
            'FULL_DAY' => $this->day($this->rep, '2027-03-01'),
            'SHORT_DAY' => $this->day($this->rep, '2027-03-02', hours: 3),
            'AUTO_CLOSED' => $this->day($this->rep, '2027-03-03', source: CloseSource::Auto),
            'HOLIDAY' => $this->day($this->rep, '2027-03-05', attributes: ['is_holiday' => true]),
            'OPEN' => AttendanceSession::factory()->create(['rep_id' => $this->rep->id, 'started_at' => '2027-03-10 06:00:00']),
        ];

        foreach ($days as $status => $day) {
            $this->getJson(self::URL."?status={$status}")
                ->assertOk()
                ->assertJsonPath('data.*.id', [$day->id])
                ->assertJsonPath('data.0.day_status', $status);
        }

        $this->getJson(self::URL.'?status=OPEN&status=SHORT_DAY')->assertJsonPath('data.*.id', [$days['OPEN']->id, $days['SHORT_DAY']->id]);
    }

    public function test_the_list_is_filtered(): void
    {
        $homs = Governorate::factory()->create();
        $stranger = $this->otherRep('أحمد');
        $stranger->governorates()->attach($homs);
        $mine = $this->day($this->rep, '2027-03-08');
        $auto = $this->day($this->rep, '2027-03-09', source: CloseSource::Auto);
        $theirs = $this->day($stranger, '2027-03-07');

        $expected = [
            "rep_id={$stranger->id}" => [$theirs->id],
            "governorate_id={$this->aleppo->id}" => [$auto->id, $mine->id],
            'from=2027-03-08&to=2027-03-08' => [$mine->id],
            'close_source=AUTO' => [$auto->id],
        ];

        foreach ($expected as $query => $ids) {
            $this->getJson(self::URL."?{$query}")->assertOk()->assertJsonPath('data.*.id', $ids);
        }

        $this->getJson(self::URL.'?status=LATE&view=all&close_source=BOSS')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status.0', 'view', 'close_source']);
    }

    public function test_a_supervisor_sees_the_representatives_of_their_governorates(): void
    {
        $stranger = $this->otherRep('أحمد');
        $mine = $this->day($this->rep, '2027-03-09');
        $this->day($stranger, '2027-03-09');
        $supervisor = User::factory()->withRole(SystemRole::Supervisor)->create();
        $supervisor->governorates()->attach($this->aleppo);
        $this->signIn($supervisor);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.*.id', [$mine->id]);
        // The stranger has no session on the 8th either, and is not seen.
        $this->getJson(self::URL.'?view=with_absences&from=2027-03-08')
            ->assertOk()
            ->assertJsonPath('data.*.rep.id', [$this->rep->id, $this->rep->id])
            ->assertJsonPath('data.*.row_type', ['SESSION', 'ABSENCE']);
    }

    public function test_work_days_without_a_session_or_a_leave_are_absences(): void
    {
        Holiday::factory()->create(['date' => '2027-03-02']);
        Leave::factory()->create(['user_id' => $this->rep->id, 'from_date' => '2027-03-03', 'to_date' => '2027-03-04', 'status' => LeaveStatus::Approved]);
        // Asked for and not approved: it excuses nothing.
        Leave::factory()->create(['user_id' => $this->rep->id, 'from_date' => '2027-03-07', 'to_date' => '2027-03-07']);
        $worked = $this->day($this->rep, '2027-03-06');
        $today = AttendanceSession::factory()->create(['rep_id' => $this->rep->id, 'started_at' => '2027-03-10 06:00:00']);

        $response = $this->getJson(self::URL.'?view=with_absences')->assertOk();

        $this->assertSame(
            ['2027-03-10', '2027-03-09', '2027-03-08', '2027-03-07', '2027-03-06', '2027-03-01'],
            $response->json('data.*.work_date'),
        );
        $this->assertSame([$today->id, null, null, null, $worked->id, null], $response->json('data.*.id'));
        $response->assertJsonPath('data.1', [
            'id' => null,
            'row_type' => 'ABSENCE',
            'rep' => ['id' => $this->rep->id, 'name' => 'سامر'],
            'work_date' => '2027-03-09',
            'day_status' => 'ABSENT',
        ]);
    }

    public function test_nobody_is_absent_before_their_account_or_after_it_was_closed(): void
    {
        $this->rep->forceFill(['created_at' => '2027-03-08 09:00:00'])->save();
        $left = $this->otherRep('أحمد', '2027-03-01 06:00:00');
        $left->forceFill(['deactivated_at' => '2027-03-03 09:00:00'])->save();

        $rows = $this->getJson(self::URL.'?status=ABSENT&from=2027-01-01&to=2027-04-01')->assertOk()->json('data');

        $this->assertSame(
            [['سامر', '2027-03-09'], ['أحمد', '2027-03-02']],
            array_map(fn (array $row): array => [$row['rep']['name'], $row['work_date']], $rows),
        );
    }

    public function test_which_filters_let_absences_in(): void
    {
        $this->rep->forceFill(['created_at' => '2027-03-06 06:00:00'])->save();
        $this->day($this->rep, '2027-03-08', hours: 3);
        $types = fn (string $query): array => $this->getJson(self::URL."?{$query}")->assertOk()->json('data.*.day_status');

        $this->assertSame(['SHORT_DAY'], $types(''));
        $this->assertSame(['ABSENT', 'SHORT_DAY', 'ABSENT'], $types('view=with_absences'));
        $this->assertSame(['ABSENT', 'ABSENT'], $types('status=ABSENT'));
        // The day worked is not an absence only because its session is left out.
        $this->assertSame(['ABSENT', 'ABSENT'], $types('status=ABSENT&status=FULL_DAY'));
        $this->assertSame(['SHORT_DAY'], $types('view=with_absences&status=SHORT_DAY'));
        $this->assertSame(['SHORT_DAY'], $types('view=with_absences&close_source=MANUAL'));
    }

    public function test_sessions_and_absences_are_paged_together(): void
    {
        $this->rep->forceFill(['created_at' => '2027-03-06 06:00:00'])->save();
        $ahmad = $this->otherRep('أحمد', '2027-03-06 06:00:00');
        $this->day($this->rep, '2027-03-08');

        $pages = array_map(
            fn (int $page): array => array_map(
                fn (array $row): string => "{$row['work_date']} {$row['rep']['id']} {$row['row_type']}",
                $this->getJson(self::URL."?view=with_absences&per_page=2&page={$page}")->assertOk()->assertJsonPath('meta.total', 6)->json('data'),
            ),
            [1, 2, 3],
        );

        $this->assertSame([
            ["2027-03-09 {$ahmad->id} ABSENCE", "2027-03-09 {$this->rep->id} ABSENCE"],
            ["2027-03-08 {$ahmad->id} ABSENCE", "2027-03-08 {$this->rep->id} SESSION"],
            ["2027-03-07 {$ahmad->id} ABSENCE", "2027-03-07 {$this->rep->id} ABSENCE"],
        ], $pages);
    }

    public function test_the_list_asks_the_same_queries_however_long_it_is(): void
    {
        $count = function (string $from): int {
            $this->signIn($this->monitoring->fresh());
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::URL."?view=with_absences&from={$from}&per_page=100")->assertOk();

            return count(DB::getQueryLog());
        };
        $this->day($this->rep, '2027-03-09');
        // The first call also fills the permissions cache.
        $count('2027-03-08');
        $short = $count('2027-03-08');
        $this->day($this->otherRep('أحمد', '2027-02-01 06:00:00'), '2027-03-08');
        $this->day($this->rep, '2027-03-07');

        $this->assertSame($short, $count('2027-02-01'));
    }

    private function otherRep(string $name, string $since = '2027-03-10 09:00:00'): User
    {
        return User::factory()->rep()->create(['name' => $name, 'created_at' => $since]);
    }

    /**
     * A day that began at 09:00 in Damascus and has ended.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function day(User $rep, string $date, int $hours = 8, CloseSource $source = CloseSource::Manual, array $attributes = []): AttendanceSession
    {
        return AttendanceSession::factory()->closed($hours, $source)->create(['rep_id' => $rep->id, 'started_at' => "{$date} 06:00:00", ...$attributes]);
    }
}
