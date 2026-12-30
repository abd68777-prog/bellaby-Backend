<?php

namespace Tests\Feature\Http\Controllers\Deductions;

use App\Enums\AuditAction;
use App\Enums\DeductionSource;
use App\Enums\NotificationType;
use App\Enums\SystemRole;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Deduction;
use App\Models\Investigation;
use App\Models\MonthClosing;
use App\Models\User;
use App\Notifications\UserNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Once;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DeductionControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/deductions';

    private User $executive;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        Notification::fake();
        $this->executive = User::factory()->withRole(SystemRole::Executive)->create();
        $this->employee = User::factory()->rep()->withRole(SystemRole::Rep)->create(['name' => 'سامر']);
        $this->actingAs($this->executive, 'clerk');
    }

    public function test_accounting_only_reads_and_others_do_not_get_in(): void
    {
        $deduction = Deduction::factory()->create();

        $this->signIn(SystemRole::Accounting);
        $this->getJson(self::URL)->assertOk();
        $this->postJson(self::URL, $this->input())->assertForbidden();
        $this->postJson(self::URL."/{$deduction->id}/reverse", ['reason' => 'خطأ'])->assertForbidden();

        $this->signIn(SystemRole::Monitoring);
        $this->getJson(self::URL)->assertForbidden();

        Auth::forgetGuards();
        $this->getJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL, $this->input())->assertUnauthorized();
        $this->postJson(self::URL."/{$deduction->id}/reverse", ['reason' => 'خطأ'])->assertUnauthorized();
    }

    public function test_a_deduction_is_recorded_told_and_logged_without_its_amount(): void
    {
        $this->postJson(self::URL, $this->input(['source' => 'ATTENDANCE']))->assertCreated()
            ->assertJsonPath('data', [
                'id' => Deduction::query()->sole()->id,
                'user' => ['id' => $this->employee->id, 'name' => 'سامر'],
                'month' => '2027-03',
                'amount' => '25.50',
                'source' => 'ATTENDANCE',
                'reason' => 'تأخير متكرر',
                'task_id' => null,
                'investigation_id' => null,
                'reverses_id' => null,
                'reversed_by_id' => null,
                'created_by' => ['id' => $this->executive->id, 'name' => $this->executive->name],
                'created_at' => '2027-03-10T09:00:00Z',
                'kind' => 'ORIGINAL',
            ]);

        $this->assertTold(NotificationType::DeductionRecorded);
        $log = AuditLog::query()->sole();
        $this->assertSame(AuditAction::DeductionCreate, $log->action);
        $this->assertSame($this->employee->id, $log->after['user_id'] ?? null);
        $this->assertArrayNotHasKey('amount', (array) $log->after);
        $this->assertArrayNotHasKey('reason', (array) $log->after);
    }

    public function test_the_same_request_sent_twice_deducts_once(): void
    {
        $headers = ['Idempotency-Key' => (string) Str::uuid()];

        $first = $this->postJson(self::URL, $this->input(), $headers)->assertCreated()->json('data.id');
        $this->postJson(self::URL, $this->input(), $headers)->assertCreated()->assertJsonPath('data.id', $first);

        $this->assertDatabaseCount('deductions', 1);
    }

    /**
     * @param  array<string, mixed>  $change
     */
    #[DataProvider('invalidInput')]
    public function test_invalid_input_receives_a_422(array $change, string $field): void
    {
        $this->postJson(self::URL, $this->input($change))->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertDatabaseEmpty('deductions');
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidInput(): array
    {
        return [
            'nobody' => [['user_id' => 999999], 'user_id'],
            'nothing deducted' => [['amount' => '0.00'], 'amount'],
            'a negative amount' => [['amount' => '-5.00'], 'amount'],
            'a number for an amount' => [['amount' => 25.5], 'amount'],
            'no such month' => [['month' => '2027-13'], 'month'],
            'an investigation, which decides by itself' => [['source' => 'INVESTIGATION'], 'source'],
            'no reason' => [['reason' => ''], 'reason'],
            'a long reason' => [['reason' => str_repeat('a', 1001)], 'reason'],
            'no such task' => [['source' => 'TASK', 'task_id' => 1], 'task_id'],
        ];
    }

    public function test_an_agents_account_is_not_deducted_from(): void
    {
        $agent = User::factory()->withRole(SystemRole::Agent)->create(['agent_id' => Agent::factory()]);

        $this->postJson(self::URL, $this->input(['user_id' => $agent->id]))->assertUnprocessable()->assertJsonValidationErrors('user_id');
    }

    public function test_a_month_begins_in_damascus(): void
    {
        // Still March there, one second before April.
        $this->travelTo('2027-03-31 20:59:59');
        $this->postJson(self::URL, $this->input(['month' => '2027-04']))->assertUnprocessable()->assertJsonPath('code', 'month_in_future');

        $this->travel(1)->seconds();
        $this->postJson(self::URL, $this->input(['month' => '2027-04']))->assertCreated();
    }

    public function test_a_closed_month_takes_no_entries(): void
    {
        $deduction = Deduction::factory()->create(['month' => '2027-02']);
        $this->postJson(self::URL, $this->input(['month' => '2027-02']))->assertCreated();
        MonthClosing::query()->where('month', '2027-02')->sole()->update(['closed_at' => now()]);

        $this->postJson(self::URL, $this->input(['month' => '2027-02']))->assertConflict()->assertJsonPath('code', 'month_closed');
        $this->postJson(self::URL."/{$deduction->id}/reverse", ['reason' => 'خطأ'])->assertConflict()->assertJsonPath('code', 'month_closed');

        $this->assertDatabaseCount('deductions', 2);
    }

    public function test_a_deactivated_employee_is_deducted_from_but_not_told(): void
    {
        $gone = User::factory()->rep()->deactivated()->create();

        $this->postJson(self::URL, $this->input(['user_id' => $gone->id]))->assertCreated();

        Notification::assertNothingSent();
    }

    public function test_a_deduction_is_taken_back_once_by_a_counter_entry(): void
    {
        $deduction = Deduction::factory()->create(['user_id' => $this->employee->id, 'amount' => '40.00', 'source' => DeductionSource::Attendance, 'month' => '2027-02']);
        $url = self::URL."/{$deduction->id}/reverse";

        $this->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $reversalId = $this->postJson($url, ['reason' => 'سُجّل بالغلط'])->assertOk()
            ->assertJsonPath('data.kind', 'REVERSAL')
            ->assertJsonPath('data.reverses_id', $deduction->id)
            ->assertJsonPath('data.user.id', $this->employee->id)
            ->assertJsonPath('data.month', '2027-02')
            ->assertJsonPath('data.amount', '40.00')
            ->assertJsonPath('data.source', 'ATTENDANCE')
            ->assertJsonPath('data.reason', 'سُجّل بالغلط')
            ->assertJsonPath('data.created_by.id', $this->executive->id)
            ->json('data.id');

        $this->assertTold(NotificationType::DeductionReversed);
        $log = AuditLog::query()->sole();
        $this->assertSame([AuditAction::DeductionReverse, $deduction->id], [$log->action, $log->entity_id]);
        $this->assertSame(['reversed_by_id' => $reversalId], $log->after);
        $this->getJson(self::URL.'?kind=ORIGINAL')->assertJsonPath('data.0.reversed_by_id', $reversalId);

        $this->postJson($url, ['reason' => 'مرة ثانية'])->assertConflict()->assertJsonPath('code', 'already_reversed');
        $this->postJson(self::URL."/{$reversalId}/reverse", ['reason' => 'عكس العكس'])->assertConflict()->assertJsonPath('code', 'already_reversed');
        $this->postJson(self::URL.'/999999/reverse', ['reason' => 'لا شيء'])->assertNotFound();
        $this->assertDatabaseCount('deductions', 2);
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('filters')]
    public function test_the_list_goes_from_the_newest_and_is_filtered(string $query, array $expected): void
    {
        $names = [];
        $names[Deduction::factory()->create(['user_id' => $this->employee->id, 'reason' => 'غياب', 'source' => DeductionSource::Attendance, 'month' => '2027-02'])->id] = 'absence';
        $this->travel(1)->minutes();
        $late = Deduction::factory()->create(['user_id' => User::factory()->create(['name' => 'ليلى']), 'reason' => 'مهمة متأخرة', 'source' => DeductionSource::Task]);
        $names[$late->id] = 'late';
        $this->travel(1)->minutes();
        $names[Deduction::factory()->reversing($late)->create(['reason' => 'تراجع'])->id] = 'reversal';

        $ids = $this->getJson(self::URL.'?'.str_replace('{employee}', (string) $this->employee->id, $query))->assertOk()->json('data.*.id');

        $this->assertSame($expected, array_map(fn (int $id): string => $names[$id], $ids));
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function filters(): array
    {
        return [
            'all' => ['', ['reversal', 'late', 'absence']],
            'employee' => ['user_id={employee}', ['absence']],
            'month' => ['month=2027-03', ['reversal', 'late']],
            'one source' => ['source=ATTENDANCE', ['absence']],
            'several sources' => ['source=ATTENDANCE&source=TASK', ['reversal', 'late', 'absence']],
            'originals' => ['kind=ORIGINAL', ['late', 'absence']],
            'reversals' => ['kind=REVERSAL', ['reversal']],
            'name' => ['q='.urlencode('سام'), ['absence']],
            'reason' => ['q='.urlencode('متأخرة'), ['late']],
        ];
    }

    public function test_an_invalid_filter_receives_a_422(): void
    {
        $this->getJson(self::URL.'?month=march&source=BONUS&kind=X&user_id=x')->assertUnprocessable()
            ->assertJsonValidationErrors(['month', 'source.0', 'kind', 'user_id']);
    }

    public function test_the_investigation_is_named_only_to_who_may_know_of_it(): void
    {
        $investigation = Investigation::factory()->create();
        Deduction::factory()->create(['user_id' => $this->employee->id, 'source' => DeductionSource::Investigation, 'investigation_id' => $investigation->id]);

        $this->getJson(self::URL)->assertJsonPath('data.0.investigation_id', $investigation->id);

        $this->signIn(SystemRole::Accounting);
        $this->getJson(self::URL)->assertJsonPath('data.0.investigation_id', null)->assertJsonPath('data.0.source', 'INVESTIGATION');

        Auth::forgetGuards();
        $this->actingAs($this->employee, 'rep')->getJson('/api/v1/me/profile')->assertOk()
            ->assertJsonPath('data.deductions.0.investigation_id', null);
    }

    public function test_the_list_takes_as_many_queries_however_long_it_is(): void
    {
        $accountant = $this->signIn(SystemRole::Accounting);
        $record = fn () => Deduction::factory()->reversing(Deduction::factory()->create(['investigation_id' => Investigation::factory()]))->create();
        $count = function () use ($accountant): int {
            // As a new request would find them.
            Auth::forgetGuards();
            Once::flush();
            $this->actingAs(User::query()->findOrFail($accountant->id), 'clerk');
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::URL)->assertOk();

            return count(DB::getQueryLog());
        };
        $record();
        $count();
        $short = $count();

        $record();
        $record();

        $this->assertSame($short, $count());
    }

    public function test_a_profile_shows_the_last_closed_month_and_those_since(): void
    {
        MonthClosing::factory()->create(['month' => '2026-12']);
        MonthClosing::factory()->create(['month' => '2027-01']);

        foreach (['2026-12', '2027-01', '2027-02', '2027-03'] as $month) {
            Deduction::factory()->create(['user_id' => $this->employee->id, 'month' => $month]);
        }

        // Somebody else's.
        Deduction::factory()->create();
        $shown = ['2027-03', '2027-02', '2027-01'];
        $url = "/api/v1/users/{$this->employee->id}/profile";

        $this->getJson($url)->assertOk()->assertJsonPath('data.deductions.*.month', $shown);

        $this->signIn(SystemRole::Accounting);
        $this->getJson($url)->assertOk()->assertJsonPath('data.deductions.*.month', $shown);

        $this->signIn(SystemRole::It);
        $this->getJson($url)->assertOk()->assertJsonPath('data.deductions', []);

        Auth::forgetGuards();
        $this->actingAs($this->employee, 'rep')->getJson('/api/v1/me/profile')->assertOk()->assertJsonPath('data.deductions.*.month', $shown);
    }

    /**
     * @param  array<string, mixed>  $change
     * @return array<string, mixed>
     */
    private function input(array $change = []): array
    {
        return ['user_id' => $this->employee->id, 'month' => '2027-03', 'amount' => '25.50', 'source' => 'OTHER', 'reason' => 'تأخير متكرر', ...$change];
    }

    private function signIn(SystemRole $role): User
    {
        Auth::forgetGuards();
        $user = User::factory()->withRole($role)->create();
        $this->actingAs($user, 'clerk');

        return $user;
    }

    private function assertTold(NotificationType $type): void
    {
        Notification::assertSentTo($this->employee, UserNotification::class, fn (UserNotification $notification): bool => $notification->type === $type);
    }
}
