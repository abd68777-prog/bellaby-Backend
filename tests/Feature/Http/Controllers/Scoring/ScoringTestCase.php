<?php

namespace Tests\Feature\Http\Controllers\Scoring;

use App\Enums\SystemRole;
use App\Enums\TaskStatus;
use App\Enums\TaskSubmissionDecision;
use App\Models\AttendanceSession;
use App\Models\Delivery;
use App\Models\DeliveryLine;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Task;
use App\Models\TaskSubmission;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Once;
use Tests\TestCase;

/**
 * Today is Wednesday 2027-03-10, so February waits to be closed: its fifth work
 * day of grace was the 6th. Everyone has had an account since the month before.
 */
abstract class ScoringTestCase extends TestCase
{
    use RefreshDatabase;

    protected const string URL = '/api/v1/scores';

    protected const string MONTH = '2027-02';

    protected User $executive;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        Notification::fake();
        $this->executive = $this->person(SystemRole::Executive, 'رنا');
        $this->signIn($this->executive);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function person(SystemRole $role, string $name, array $attributes = []): User
    {
        $factory = $role === SystemRole::Rep ? User::factory()->rep() : User::factory();

        return $factory->withRole($role)->create(['name' => $name, 'created_at' => '2027-01-15 09:00:00', ...$attributes]);
    }

    protected function signIn(User $user): void
    {
        Auth::forgetGuards();
        Once::flush();
        $this->actingAs($user, $user->hasRole(SystemRole::Rep) ? 'rep' : 'clerk');
    }

    /**
     * @return array<string, mixed> The contract's `MonthlyScore`.
     */
    protected function score(User $user, string $month = self::MONTH): array
    {
        $this->signIn($this->executive);

        return $this->getJson(self::URL."?month={$month}&user_id={$user->id}")->assertOk()->assertJsonCount(1, 'data')->json('data.0');
    }

    /**
     * @param  array<string, array{0: int|float, 1: int|float}|null>  $expected  The raw value and the points out of the weight, by indicator. Null when it was not measured.
     */
    protected function assertIndicators(array $expected, User $user, string $month = self::MONTH): void
    {
        $kpis = array_column($this->score($user, $month)['kpis'], null, 'key');
        $shown = [];

        foreach (array_keys($expected) as $key) {
            $shown[$key] = $kpis[$key]['score'] === null ? $kpis[$key]['raw_value'] : [$kpis[$key]['raw_value'], $kpis[$key]['score']];
        }

        $this->assertEquals($expected, $shown);
    }

    /**
     * Tasks due in the middle of a month, of which some were done in time.
     */
    protected function tasks(User $user, int $onTime, int $due, string $dueAt = '2027-02-15 09:00:00'): void
    {
        for ($i = 0; $i < $due; $i++) {
            $task = Task::factory()->create([
                'assignee_id' => $user->id,
                'assigned_by' => $this->executive->id,
                'due_at' => $dueAt,
                'status' => $i < $onTime ? TaskStatus::Approved : TaskStatus::New,
            ]);

            if ($i < $onTime) {
                TaskSubmission::factory()->for($task)->create(['submitted_at' => $dueAt, 'decision' => TaskSubmissionDecision::Accepted]);
            }
        }
    }

    /**
     * Visits that ended, on the last day of February unless told otherwise.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function visits(User $rep, int $count, array $attributes = []): void
    {
        $startedAt = $attributes['started_at'] ?? '2027-02-28 08:00:00';

        Visit::factory()->count($count)->create([
            'rep_id' => $rep->id,
            'started_at' => $startedAt,
            'ended_at' => CarbonImmutable::parse($startedAt)->addMinutes(20),
            'verification_status' => 'OK',
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function workedDay(User $rep, string $date, int $hours = 8, array $attributes = []): AttendanceSession
    {
        return AttendanceSession::factory()->closed($hours)->create(['rep_id' => $rep->id, 'started_at' => "{$date} 06:00:00", ...$attributes]);
    }

    /**
     * The one category that every month waits for.
     */
    protected function transport(): ExpenseCategory
    {
        return ExpenseCategory::query()->where('system_key', 'TRANSPORT')->sole();
    }

    /**
     * What the accountant enters once a month is over.
     */
    protected function expensesOf(string $month, string $enteredAt = '2027-03-05 09:00:00'): Expense
    {
        return Expense::factory()->create([
            'month' => $month,
            'expense_category_id' => $this->transport()->id,
            'entered_by' => $this->executive->id,
            'entered_at' => $enteredAt,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function delivery(array $attributes, int $quantity = 10): DeliveryLine
    {
        return DeliveryLine::factory()->for(Delivery::factory()->state(['delivered_at' => '2027-02-10 09:00:00', ...$attributes]))->create(['quantity' => $quantity]);
    }
}
