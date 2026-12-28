<?php

namespace Tests\Feature\Http\Controllers\Settings;

use App\Enums\AuditAction;
use App\Enums\SettingGroup;
use App\Enums\SystemRole;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SettingsControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/settings';

    private User $executive;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->executive = User::factory()->withRole(SystemRole::Executive)->create();
        $this->actingAs($this->executive, 'clerk');
    }

    public function test_anyone_signed_in_reads_the_settings_in_force(): void
    {
        $this->actingAs(User::factory()->rep()->withRole(SystemRole::Rep)->create(), 'rep');

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.workday_hours', 8)
            ->assertJsonPath('data.report_deadline_work_days.QUARTERLY', 7)
            ->assertJsonPath('data.timezone', 'Asia/Damascus')
            ->assertJsonPath('data.payment_due_soon_days', 3);
    }

    public function test_a_guest_receives_a_401_and_other_roles_a_403_on_a_change(): void
    {
        $this->actingAs(User::factory()->withRole(SystemRole::It)->create(), 'clerk');
        $this->patchJson(self::URL, ['workday_hours' => 9])->assertForbidden();

        Auth::forgetGuards();
        $this->getJson(self::URL)->assertUnauthorized();
        $this->patchJson(self::URL, ['workday_hours' => 9])->assertUnauthorized();
        $this->assertDatabaseCount('settings', 0);
    }

    public function test_only_the_sent_fields_change_and_the_log_keeps_them(): void
    {
        $this->patchJson(self::URL, [
            'payment_alert_days_before' => 5,
            'report_deadline_work_days' => ['ANNUAL' => 20],
            'timezone' => 'Europe/Paris',
        ])->assertOk()
            ->assertJsonPath('data.payment_alert_days_before', 5)
            ->assertJsonPath('data.payment_due_soon_days', 5)
            ->assertJsonPath('data.report_deadline_work_days', ['MONTHLY' => 3, 'QUARTERLY' => 7, 'ANNUAL' => 20])
            ->assertJsonPath('data.timezone', 'Asia/Damascus');
        $this->patchJson(self::URL, ['workday_hours' => 9])->assertOk()->assertJsonPath('data.payment_alert_days_before', 5);

        $this->assertSame(9, Setting::valuesOf(SettingGroup::General)['workday_hours']);
        $logs = AuditLog::query()->orderBy('id')->get();
        $this->assertSame([AuditAction::SettingUpdate, AuditAction::SettingUpdate], $logs->pluck('action')->all());
        $this->assertSame(['workday_hours' => 8], $logs[1]->before);
        $this->assertSame(['workday_hours' => 9], $logs[1]->after);
        $this->assertSame(['payment_alert_days_before', 'report_deadline_work_days'], array_keys($logs[0]->after ?? []));
    }

    public function test_saving_what_is_in_force_logs_nothing(): void
    {
        $this->patchJson(self::URL, ['workday_hours' => 8])->assertOk();
        $this->patchJson(self::URL, [])->assertOk();

        $this->assertDatabaseCount('audit_logs', 0);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function wrongInputs(): array
    {
        return [
            'below the minimum' => [['visit_range_m' => 49], 'visit_range_m'],
            'above the maximum' => [['workday_hours' => 13], 'workday_hours'],
            'a fraction' => [['workday_hours' => 7.5], 'workday_hours'],
            'a text' => [['workday_hours' => '8'], 'workday_hours'],
            'nothing' => [['workday_hours' => null], 'workday_hours'],
            'a deadline of no days' => [['report_deadline_work_days' => ['MONTHLY' => 0]], 'report_deadline_work_days.MONTHLY'],
            'not a list of deadlines' => [['report_deadline_work_days' => 3], 'report_deadline_work_days'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('wrongInputs')]
    public function test_a_wrong_input_receives_a_422(array $input, string $field): void
    {
        $this->patchJson(self::URL, $input)->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('settings', 0);
    }
}
