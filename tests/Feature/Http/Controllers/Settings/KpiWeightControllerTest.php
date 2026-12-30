<?php

namespace Tests\Feature\Http\Controllers\Settings;

use App\Enums\AuditAction;
use App\Enums\Kpi;
use App\Enums\SystemRole;
use App\Models\AuditLog;
use App\Models\KpiWeightSet;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class KpiWeightControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/kpi-weights';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->withRole(SystemRole::Executive)->create(), 'clerk');
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function input(int $tasks = 70, int $operations = 30, array $changes = []): array
    {
        return [
            'role_key' => 'warehouse_worker',
            'effective_month' => '2027-04',
            'weights' => [
                ['kpi_key' => 'tasks_on_time', 'weight' => $tasks],
                ['kpi_key' => 'operations_accuracy', 'weight' => $operations],
            ],
            ...$changes,
        ];
    }

    /**
     * @return list<int>
     */
    private function weightsIn(string $month): array
    {
        return array_column($this->getJson(self::URL."?role_key=warehouse_worker&month={$month}")->assertOk()->json('data.0.weights'), 'weight');
    }

    public function test_only_kpi_manage_changes_them_and_scores_view_reads_them(): void
    {
        $this->actingAs(User::factory()->withRole(SystemRole::Monitoring)->create(), 'clerk');
        $this->getJson(self::URL)->assertOk();
        $this->putJson(self::URL, $this->input())->assertForbidden();

        $this->actingAs(User::factory()->withRole(SystemRole::It)->create(), 'clerk');
        $this->getJson(self::URL)->assertForbidden();

        Auth::forgetGuards();
        $this->getJson(self::URL)->assertUnauthorized();
        $this->putJson(self::URL, $this->input())->assertUnauthorized();
    }

    public function test_every_role_but_the_executives_starts_with_weights_that_total_100(): void
    {
        $rows = array_column($this->getJson(self::URL)->assertOk()->json('data'), null, 'role_key');

        $this->assertEqualsCanonicalizing(array_column(SystemRole::rated(), 'value'), array_keys($rows));
        $this->assertCount(11, $rows);

        foreach (SystemRole::rated() as $role) {
            $row = $rows[$role->value];

            $this->assertSame(100, array_sum(array_column($row['weights'], 'weight')), $role->value);
            $this->assertNotContains(0, array_column($row['weights'], 'weight'), $role->value);
            $this->assertSame(array_column(Kpi::of($role), 'value'), array_column($row['weights'], 'kpi_key'));
            // The migration's keys are the enum's.
            $this->assertEqualsCanonicalizing(array_column(Kpi::of($role), 'value'), array_keys(KpiWeightSet::inForce($role, '2027-03')->weights));
        }

        $this->assertSame([
            'role_key' => 'warehouse_worker',
            'effective_month' => '2026-01',
            'weights' => [
                ['kpi_key' => 'tasks_on_time', 'label' => 'إنجاز المهام بوقتها', 'weight' => 60],
                ['kpi_key' => 'operations_accuracy', 'label' => 'دقة العمليات', 'weight' => 40],
            ],
            'role_name' => 'عامل المستودع',
            'scheduled' => null,
        ], $rows['warehouse_worker']);
    }

    public function test_a_change_starts_next_month_and_shows_as_scheduled_until_then(): void
    {
        $this->putJson(self::URL, $this->input())->assertOk()
            ->assertJsonPath('data.effective_month', '2027-04')
            ->assertJsonPath('data.weights.0', ['kpi_key' => 'tasks_on_time', 'label' => 'إنجاز المهام بوقتها', 'weight' => 70]);

        $this->assertSame([60, 40], $this->weightsIn('2027-03'));
        $this->assertSame([70, 30], $this->weightsIn('2027-04'));
        $this->getJson(self::URL.'?role_key=warehouse_worker')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.scheduled.effective_month', '2027-04')
            ->assertJsonPath('data.0.scheduled.weights.1.weight', 30);

        $this->travelTo('2027-04-02 09:00:00');
        $this->getJson(self::URL.'?role_key=warehouse_worker')->assertOk()
            ->assertJsonPath('data.0.effective_month', '2027-04')
            ->assertJsonPath('data.0.scheduled', null);
        // What is in force now is not to come, seen from an older month either.
        $this->getJson(self::URL.'?role_key=warehouse_worker&month=2027-02')->assertOk()
            ->assertJsonPath('data.0.effective_month', '2026-01')
            ->assertJsonPath('data.0.scheduled', null);
    }

    public function test_the_nearest_of_two_scheduled_changes_shows_and_each_is_kept(): void
    {
        $this->putJson(self::URL, $this->input(80, 20, ['effective_month' => '2027-06']))->assertOk();
        $this->putJson(self::URL, $this->input(70, 30))->assertOk();
        // Again for the same month: it replaces the first.
        $this->putJson(self::URL, $this->input(100, 0))->assertOk();

        $this->getJson(self::URL.'?role_key=warehouse_worker')->assertJsonPath('data.0.scheduled.effective_month', '2027-04');
        $this->assertSame([100, 0], $this->weightsIn('2027-05'));
        $this->assertSame([80, 20], $this->weightsIn('2027-06'));
        $this->assertSame(3, KpiWeightSet::query()->where('role_key', 'warehouse_worker')->count());
    }

    public function test_the_month_turns_at_midnight_in_damascus(): void
    {
        // Already April there, still March in UTC.
        $this->travelTo('2027-03-31 21:30:00');

        $this->putJson(self::URL, $this->input())->assertUnprocessable()->assertJsonValidationErrors(['effective_month' => 'الشهر التالي']);
        $this->putJson(self::URL, $this->input(changes: ['effective_month' => '2027-05']))->assertOk();
    }

    public function test_weights_that_do_not_total_100_have_their_own_code(): void
    {
        $this->putJson(self::URL, $this->input(70, 20))->assertUnprocessable()
            ->assertJsonPath('code', 'weights_must_total_100')
            ->assertJsonValidationErrors('weights');

        $this->assertSame(1, KpiWeightSet::query()->where('role_key', 'warehouse_worker')->count());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function badInput(): array
    {
        $tasks = ['kpi_key' => 'tasks_on_time', 'weight' => 100];

        return [
            'the current month' => [['effective_month' => '2027-03'], 'effective_month'],
            'no month' => [['effective_month' => '2027-13'], 'effective_month'],
            'the executive has no score' => [['role_key' => 'executive'], 'role_key'],
            'an unknown role' => [['role_key' => 'accountant'], 'role_key'],
            'a missing indicator' => [['weights' => [$tasks]], 'weights'],
            'an indicator twice' => [['weights' => [$tasks, $tasks]], 'weights.0.kpi_key'],
            "another role's indicator" => [['weights' => [$tasks, ['kpi_key' => 'sales', 'weight' => 0]]], 'weights.1.kpi_key'],
            'a fraction' => [['weights' => [['kpi_key' => 'tasks_on_time', 'weight' => 99.5], ['kpi_key' => 'operations_accuracy', 'weight' => 0.5]]], 'weights.0.weight'],
            'a negative weight' => [['weights' => [['kpi_key' => 'tasks_on_time', 'weight' => 110], ['kpi_key' => 'operations_accuracy', 'weight' => -10]]], 'weights.1.weight'],
            'no list' => [['weights' => 'x'], 'weights'],
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    #[DataProvider('badInput')]
    public function test_it_refuses_a_wrong_field(array $changes, string $field): void
    {
        $this->putJson(self::URL, $this->input(changes: $changes))->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonValidationErrors($field);
    }

    public function test_the_list_refuses_a_wrong_month_and_a_role_without_weights(): void
    {
        $this->getJson(self::URL.'?month=2027-3')->assertUnprocessable()->assertJsonValidationErrors('month');
        $this->getJson(self::URL.'?role_key=executive')->assertUnprocessable()->assertJsonValidationErrors('role_key');
    }

    public function test_a_change_is_audited_once_with_what_was_in_force(): void
    {
        $this->putJson(self::URL, $this->input())->assertOk();
        $this->putJson(self::URL, $this->input())->assertOk();

        $entry = AuditLog::query()->where('action', AuditAction::KpiWeightUpdate)->sole();
        $this->assertEquals(['tasks_on_time' => 60, 'operations_accuracy' => 40], $entry->before['weights']);
        $this->assertEquals(['role_key' => 'warehouse_worker', 'effective_month' => '2027-04', 'weights' => ['tasks_on_time' => 70, 'operations_accuracy' => 30]], $entry->after);
    }
}
