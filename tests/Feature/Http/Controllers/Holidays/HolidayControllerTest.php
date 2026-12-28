<?php

namespace Tests\Feature\Http\Controllers\Holidays;

use App\Enums\AuditAction;
use App\Enums\SystemRole;
use App\Models\AuditLog;
use App\Models\Holiday;
use App\Models\User;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class HolidayControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/holidays';

    private User $executive;

    protected function setUp(): void
    {
        parent::setUp();

        // 22:00 UTC is already 2027-03-10 in Damascus.
        $this->travelTo('2027-03-09 22:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->executive = User::factory()->withRole(SystemRole::Executive)->create();
        $this->actingAs($this->executive, 'clerk');
    }

    /**
     * @return list<string>
     */
    private function dates(): array
    {
        return Holiday::query()->orderBy('date')->pluck('date')->all();
    }

    public function test_only_holidays_manage_changes_them_with_a_401_or_a_403(): void
    {
        $holiday = Holiday::factory()->create(['date' => '2027-04-01']);
        $input = ['date' => '2027-04-02', 'name' => 'x'];
        $this->actingAs(User::factory()->withRole(SystemRole::It)->create(), 'clerk');

        $this->postJson(self::URL, $input)->assertForbidden();
        $this->deleteJson(self::URL."/{$holiday->id}")->assertForbidden();

        Auth::forgetGuards();
        $this->getJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL, $input)->assertUnauthorized();
        $this->deleteJson(self::URL."/{$holiday->id}")->assertUnauthorized();
    }

    public function test_a_rep_reads_the_holidays_in_date_order_and_of_a_year(): void
    {
        Holiday::factory()->create(['date' => '2028-01-01', 'name' => 'b', 'created_by' => $this->executive->id]);
        Holiday::factory()->create(['date' => '2027-12-31', 'name' => 'a', 'created_by' => $this->executive->id]);
        $this->actingAs(User::factory()->rep()->withRole(SystemRole::Rep)->create(), 'rep');

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.*.name', ['a', 'b'])
            ->assertJsonPath('data.0.date', '2027-12-31')
            ->assertJsonPath('data.0.created_by.id', $this->executive->id);
        $this->getJson(self::URL.'?year=2028')->assertOk()->assertJsonPath('data.*.name', ['b']);

        // The contract names no 422 for the list.
        $this->withoutContractCheck();
        $this->getJson(self::URL.'?year=abc')->assertUnprocessable();
    }

    public function test_the_list_takes_two_queries_however_many_there_are(): void
    {
        Holiday::factory()->count(3)->create();

        $this->expectsDatabaseQueryCount(2);
        $this->getJson(self::URL)->assertOk()->assertJsonCount(3, 'data');
    }

    public function test_a_holiday_of_today_is_added_with_a_201_and_logged(): void
    {
        $this->postJson(self::URL, ['date' => '2027-03-10', 'name' => 'عيد'])->assertCreated()
            ->assertJsonPath('data.date', '2027-03-10')
            ->assertJsonPath('data.created_by.name', $this->executive->name);

        $log = AuditLog::query()->sole();
        $this->assertSame(AuditAction::HolidayCreate, $log->action);
        $this->assertSame('2027-03-10', $log->after['date'] ?? null);
    }

    public function test_a_range_adds_a_day_for_each_date_and_returns_the_first(): void
    {
        $this->postJson(self::URL, ['date' => '2027-03-30', 'to' => '2027-04-02', 'name' => 'عيد'])->assertCreated()
            ->assertJsonPath('data.date', '2027-03-30');

        $this->assertSame(['2027-03-30', '2027-03-31', '2027-04-01', '2027-04-02'], $this->dates());
        $this->assertSame(4, AuditLog::query()->count());
    }

    public function test_a_past_date_receives_a_422_holiday_in_past(): void
    {
        // Yesterday in Damascus, today still in UTC.
        $this->postJson(self::URL, ['date' => '2027-03-09', 'name' => 'x'])->assertUnprocessable()
            ->assertJsonPath('code', 'holiday_in_past')
            ->assertJsonValidationErrors('date');

        $this->assertSame([], $this->dates());
    }

    public function test_a_date_added_before_receives_a_422_holiday_duplicate_and_nothing_is_added(): void
    {
        Holiday::factory()->create(['date' => '2027-04-02']);

        $this->postJson(self::URL, ['date' => '2027-04-01', 'to' => '2027-04-03', 'name' => 'x'])->assertUnprocessable()
            ->assertJsonPath('code', 'holiday_duplicate')
            ->assertJsonValidationErrors('date');

        $this->assertSame(['2027-04-02'], $this->dates());
        $this->assertSame(0, AuditLog::query()->count());
    }

    public function test_wrong_input_receives_a_422(): void
    {
        $this->postJson(self::URL)->assertUnprocessable()->assertJsonValidationErrors(['date', 'name']);
        $this->postJson(self::URL, ['date' => '2027-04-05', 'to' => '2027-04-04', 'name' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->postJson(self::URL, ['date' => '2027-04-05', 'to' => '2028-04-05', 'name' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('to');
    }

    public function test_a_coming_holiday_is_deleted_with_a_204_and_logged(): void
    {
        $holiday = Holiday::factory()->create(['date' => '2027-03-11']);

        $this->deleteJson(self::URL."/{$holiday->id}")->assertNoContent();

        $this->assertModelMissing($holiday);
        $this->assertSame(AuditAction::HolidayDelete, AuditLog::query()->sole()->action);
    }

    public function test_a_holiday_of_today_or_the_past_receives_a_409(): void
    {
        foreach (['2027-03-10', '2027-03-01'] as $date) {
            $holiday = Holiday::factory()->create(['date' => $date]);

            $this->deleteJson(self::URL."/{$holiday->id}")->assertConflict()->assertJsonPath('code', 'holiday_in_past');
            $this->assertModelExists($holiday);
        }
    }

    public function test_an_unknown_holiday_receives_a_404(): void
    {
        $this->deleteJson(self::URL.'/999999')->assertNotFound();
    }

    public function test_an_added_holiday_moves_the_deadlines_counted_in_work_hours(): void
    {
        // Wednesday noon in Damascus; Thursday is taken off, Friday is off.
        $from = CarbonImmutable::parse('2027-03-10T09:00:00Z');
        $calendar = app(BusinessCalendar::class);
        $this->assertSame('2027-03-11T09:00:00Z', $calendar->addWorkHours($from, 24)->toIso8601ZuluString());

        $this->postJson(self::URL, ['date' => '2027-03-11', 'name' => 'x'])->assertCreated();

        $this->assertSame('2027-03-13T09:00:00Z', app(BusinessCalendar::class)->addWorkHours($from, 24)->toIso8601ZuluString());
    }
}
