<?php

namespace Tests\Feature\Http\Controllers\Reports;

use App\Enums\CloseSource;
use App\Enums\DeductionSource;
use App\Enums\Department;
use App\Enums\LeaveStatus;
use App\Enums\SystemRole;
use App\Models\AttendanceSession;
use App\Models\Deduction;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\MonthClosing;
use App\Models\User;
use App\Support\Holidays;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Excel as ExcelFormat;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class AccountingReportControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string ATTENDANCE = '/api/v1/accounting/attendance-report';

    private const string DEDUCTIONS = '/api/v1/accounting/deductions-report';

    protected function setUp(): void
    {
        parent::setUp();

        // A Wednesday. The 5th was a Friday.
        $this->travelTo('2027-03-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->withoutContractFields('data.rows.*._kind', 'data.rows.*._reverses_id');
        $this->actingAs(User::factory()->withRole(SystemRole::Accounting)->create(), 'clerk');
    }

    public function test_only_accounting_and_the_executive_open_them(): void
    {
        Auth::forgetGuards();

        foreach ([self::ATTENDANCE, self::DEDUCTIONS] as $url) {
            $this->getJson("{$url}?month=2027-03")->assertUnauthorized();
        }

        $this->actingAs(User::factory()->withRole(SystemRole::Monitoring)->create(), 'clerk');

        foreach ([self::ATTENDANCE, self::DEDUCTIONS] as $url) {
            $this->getJson("{$url}?month=2027-03")->assertForbidden();
        }

        Auth::forgetGuards();
        $this->actingAs(User::factory()->withRole(SystemRole::Executive)->create(), 'clerk');

        foreach ([self::ATTENDANCE, self::DEDUCTIONS] as $url) {
            $this->getJson("{$url}?month=2027-03")->assertOk();
        }
    }

    public function test_they_take_a_month_that_has_begun(): void
    {
        foreach ([self::ATTENDANCE, self::DEDUCTIONS] as $url) {
            $this->getJson($url)->assertUnprocessable()->assertJsonValidationErrors('month');
            $this->getJson("{$url}?month=march&format=pdf")->assertUnprocessable()->assertJsonValidationErrors(['month', 'format']);
            $this->getJson("{$url}?month=2027-04")->assertUnprocessable()->assertJsonPath('code', 'month_in_future');
        }
    }

    public function test_every_work_day_gone_by_is_worked_on_leave_or_missed(): void
    {
        Holiday::factory()->create(['date' => '2027-03-04']);
        $sami = $this->rep('سامي', '2027-02-01', ['department' => Department::ScientificOffice]);
        $this->workDay($sami, '2027-03-01');
        $this->workDay($sami, '2027-03-02', 5);
        $this->workDay($sami, '2027-03-03', 5, CloseSource::Auto);
        // Work on a holiday, in another month and today: none counts.
        AttendanceSession::factory()->closed()->create(['rep_id' => $sami->id, 'started_at' => '2027-03-04 06:00:00', 'is_holiday' => true]);
        $this->workDay($sami, '2027-02-28');
        $this->workDay($sami, '2027-03-10', 2);
        // On leave from the 6th to the 7th, but worked on the 7th.
        Leave::factory()->create(['user_id' => $sami->id, 'from_date' => '2027-03-05', 'to_date' => '2027-03-07', 'status' => LeaveStatus::Approved]);
        Leave::factory()->create(['user_id' => $sami->id, 'from_date' => '2027-03-08', 'to_date' => '2027-03-08', 'status' => LeaveStatus::Pending]);
        $this->workDay($sami, '2027-03-07');
        // Joined on the 7th; left on the 2nd.
        $this->rep('نور', '2027-03-07 10:00:00');
        $this->rep('هادي', '2027-02-01', ['deactivated_at' => '2027-03-02 10:00:00']);

        $response = $this->getJson(self::ATTENDANCE.'?month=2027-03')->assertOk()
            ->assertJsonPath('data.key', 'attendance-report')
            ->assertJsonPath('data.is_final', false)
            ->assertJsonPath('data.columns.*.key', ['employee', 'department', 'work_days', 'present_days', 'absences', 'short_days', 'leave_days', 'auto_closed']);

        $this->assertSame([
            ['employee' => 'سامي', 'department' => 'المكتب العلمي', 'work_days' => 7, 'present_days' => 4, 'absences' => 2, 'short_days' => 1, 'leave_days' => 1, 'auto_closed' => 1],
            ['employee' => 'نور', 'department' => null, 'work_days' => 2, 'present_days' => 0, 'absences' => 2, 'short_days' => 0, 'leave_days' => 0, 'auto_closed' => 0],
            ['employee' => 'هادي', 'department' => null, 'work_days' => 1, 'present_days' => 0, 'absences' => 1, 'short_days' => 0, 'leave_days' => 0, 'auto_closed' => 0],
        ], $response->json('data.rows'));
        $this->assertSame(['work_days' => 10, 'present_days' => 4, 'absences' => 5, 'short_days' => 1, 'leave_days' => 1, 'auto_closed' => 1], $response->json('data.totals'));
    }

    public function test_a_day_with_two_sessions_counts_once_and_its_hours_add_up(): void
    {
        foreach (['قصير' => [3, CloseSource::Manual], 'كامل' => [5, CloseSource::Manual], 'مغلق' => [1, CloseSource::Auto]] as $name => [$hours, $source]) {
            $rep = $this->rep($name, '2027-03-08 20:30:00');
            $this->workDay($rep, '2027-03-09', 3);
            AttendanceSession::factory()->closed($hours, $source)->create(['rep_id' => $rep->id, 'started_at' => '2027-03-09 11:00:00']);
        }

        $rows = $this->getJson(self::ATTENDANCE.'?month=2027-03')->assertOk()->json('data.rows');

        $this->assertSame([1, 1, 1], array_column($rows, 'work_days'));
        $this->assertSame([1, 1, 1], array_column($rows, 'present_days'));
        $this->assertSame([1, 0, 0], array_column($rows, 'short_days'));
        $this->assertSame([0, 0, 1], array_column($rows, 'auto_closed'));
    }

    public function test_a_day_made_a_holiday_after_work_began_counts_for_nobody(): void
    {
        $worked = $this->rep('أ', '2027-03-08 10:00:00');
        $this->rep('ب', '2027-03-08 10:00:00');
        $this->workDay($worked, '2027-03-09');
        $url = self::ATTENDANCE.'?month=2027-03';
        $this->getJson($url)->assertJsonPath('data.rows.*.work_days', [1, 1]);

        Holiday::factory()->create(['date' => '2027-03-09']);
        app(Holidays::class)->forget();

        $this->getJson($url)->assertOk()->assertJsonPath('data.rows', []);
    }

    public function test_the_attendance_takes_as_many_queries_however_many_there_are(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::ATTENDANCE.'?month=2027-03')->assertOk();

            return count(DB::getQueryLog());
        };
        $this->workDay($this->rep('أ', '2027-02-01'), '2027-03-01');
        $count();
        $short = $count();

        $this->workDay($this->rep('ب', '2027-02-01'), '2027-03-01');
        $this->workDay($this->rep('ج', '2027-02-01'), '2027-03-02');

        $this->assertSame($short, $count());
    }

    public function test_a_reversed_deduction_has_two_lines_and_the_total_is_the_net(): void
    {
        $sami = User::factory()->create(['name' => 'سامي', 'department' => Department::Sales]);
        // Already the 2nd in Damascus.
        $this->travelTo('2027-03-01 22:30:00');
        $taken = Deduction::factory()->create(['user_id' => $sami->id, 'amount' => '40.00', 'reason' => 'غياب', 'source' => DeductionSource::Attendance]);
        Deduction::factory()->create(['user_id' => $sami->id, 'amount' => '15.50', 'reason' => 'تأخير']);
        $this->travelTo('2027-03-10 09:00:00');
        Deduction::factory()->reversing($taken)->create(['reason' => 'خطأ']);
        Deduction::factory()->create(['month' => '2027-02']);

        $response = $this->getJson(self::DEDUCTIONS.'?month=2027-03')->assertOk()
            ->assertJsonPath('data.columns.*.key', ['employee', 'department', 'date', 'source', 'reason', 'amount', 'reverses_id'])
            ->assertJsonPath('data.totals', ['amount' => '15.50']);

        $line = ['employee' => 'سامي', 'department' => 'المبيعات'];
        $this->assertSame([
            [...$line, 'date' => '2027-03-02', 'source' => 'دوام', 'reason' => 'غياب', 'amount' => '40.00', 'reverses_id' => null, '_kind' => 'ORIGINAL', '_reverses_id' => null],
            [...$line, 'date' => '2027-03-10', 'source' => 'دوام', 'reason' => 'خطأ', 'amount' => '-40.00', 'reverses_id' => $taken->id, '_kind' => 'REVERSAL', '_reverses_id' => $taken->id],
            [...$line, 'date' => '2027-03-02', 'source' => 'أخرى', 'reason' => 'تأخير', 'amount' => '15.50', 'reverses_id' => null, '_kind' => 'ORIGINAL', '_reverses_id' => null],
        ], $response->json('data.rows'));
    }

    public function test_the_file_is_named_by_its_month_and_whether_it_is_final(): void
    {
        $sami = User::factory()->create(['name' => 'سامي']);
        Deduction::factory()->create(['user_id' => $sami->id, 'month' => '2027-02', 'amount' => '1250.50', 'reason' => '=1+1']);
        $url = self::DEDUCTIONS.'?month=2027-02&format=xlsx';

        $this->assertStringContainsString('deductions-report-2027-02-provisional.xlsx', (string) $this->get($url)->assertOk()->headers->get('Content-Disposition'));
        MonthClosing::factory()->create(['month' => '2027-02']);
        $file = $this->get($url)->assertOk();
        $this->assertStringContainsString('deductions-report-2027-02-final.xlsx', (string) $file->headers->get('Content-Disposition'));
        $this->getJson(self::ATTENDANCE.'?month=2027-02')->assertOk()->assertJsonPath('data.is_final', true);

        $path = tempnam(sys_get_temp_dir(), 'report');
        file_put_contents($path, $file->streamedContent());
        $cells = IOFactory::createReader(ExcelFormat::XLSX)->load($path)->getActiveSheet()->toArray(formatData: false);
        unlink($path);

        $this->assertSame('تقرير الخصومات', $cells[0][0]);
        $this->assertSame(['الحالة', 'نهائي'], array_slice($cells[2], 0, 2));
        $this->assertSame(['الموظف', 'القسم', 'التاريخ', 'المصدر', 'السبب', 'المبلغ', 'يعكس الخصم رقم'], $cells[5]);
        // The reason stays a text and the amount is a number.
        $this->assertSame(['سامي', null, '2027-03-10', 'أخرى', '=1+1', 1250.5, null], $cells[6]);
        $this->assertSame(['المجموع', null, null, null, null, 1250.5, null], $cells[7]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function rep(string $name, string $since, array $attributes = []): User
    {
        return User::factory()->rep()->create(['name' => $name, 'created_at' => $since, ...$attributes]);
    }

    private function workDay(User $rep, string $date, int $hours = 8, CloseSource $source = CloseSource::Manual): void
    {
        AttendanceSession::factory()->closed($hours, $source)->create(['rep_id' => $rep->id, 'started_at' => "{$date} 06:00:00"]);
    }
}
