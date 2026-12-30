<?php

namespace Tests\Feature\Jobs;

use App\Actions\CloseMonth;
use App\Actions\SaveDeduction;
use App\Actions\SaveManualRating;
use App\Actions\SaveMonthBudget;
use App\Alerts\MonthClosingWaitingAlert;
use App\Enums\AuditAction;
use App\Enums\DeliveryStatus;
use App\Enums\NotificationType;
use App\Enums\RatingScale;
use App\Enums\ReturnStatus;
use App\Enums\SystemRole;
use App\Jobs\CloseMonths;
use App\Jobs\RecordLowStock;
use App\Jobs\SendScheduledAlert;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\CustomerReturn;
use App\Models\Deduction;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Item;
use App\Models\Location;
use App\Models\ManualRating;
use App\Models\MonthClosing;
use App\Models\MonthlyCustomerScore;
use App\Models\MonthlyScore;
use App\Models\MonthWinner;
use App\Models\StockMovement;
use App\Models\User;
use App\Notifications\UserNotification;
use Closure;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Http\Controllers\Scoring\ScoringTestCase;

/**
 * The jobs of the night that end a month.
 */
class CloseMonthsTest extends ScoringTestCase
{
    public function test_a_month_is_closed_after_its_fifth_work_day(): void
    {
        $this->startInFebruary();
        $this->expensesOf(self::MONTH);
        $worker = $this->person(SystemRole::WarehouseWorker, 'باسم', ['created_at' => '2027-02-01 09:00:00']);
        $accountant = $this->person(SystemRole::Accounting, 'هبة', ['created_at' => '2027-02-01 09:00:00']);
        ManualRating::factory()->create(['user_id' => $accountant->id, 'month' => self::MONTH, 'score' => RatingScale::VeryGood]);
        $this->tasks($worker, 1, 2);

        // The last moment of the fifth.
        $this->travelTo('2027-03-06 20:59:59');
        $this->close();
        $this->assertFalse(MonthClosing::isClosed(self::MONTH));

        $this->travelTo('2027-03-06 21:30:00');
        $this->close();
        $this->close();

        $closing = MonthClosing::query()->where('month', self::MONTH)->sole();
        $this->assertSame('2027-03-06 21:30:00', $closing->closed_at?->toDateTimeString());
        $this->assertSame([['50.00', 'FINAL', 2], ['80.00', 'FINAL', 1]], MonthlyScore::query()->orderBy('user_id')->get()
            ->map(fn (MonthlyScore $score): array => [$score->total, $score->status->value, $score->rank])->all());
        $this->assertDatabaseCount('month_winners', 1);
        $this->assertSame(1, DB::table('audit_logs')->where('action', AuditAction::MonthClosingClose)->count());
        $this->assertTold($accountant, NotificationType::DeductionsFinal, $closing->id);
        $this->assertTold($this->executive, NotificationType::EmployeeOfMonthReady, MonthWinner::query()->sole()->id);
        Notification::assertNothingSentTo($worker);
    }

    public function test_a_missing_rating_holds_the_month_and_those_after_it(): void
    {
        $this->expensesOf('2027-01');
        $this->expensesOf(self::MONTH);
        $accountant = $this->person(SystemRole::Accounting, 'هبة');
        ManualRating::factory()->create(['user_id' => $accountant->id, 'month' => self::MONTH]);

        // January, when the accounts were opened, waits for its own.
        $this->close();
        $this->assertNull(MonthClosing::lastClosed());

        ManualRating::factory()->create(['user_id' => $accountant->id, 'month' => '2027-01']);
        $this->close();
        $this->assertSame(['2027-01', self::MONTH], MonthClosing::query()->whereNotNull('closed_at')->orderBy('month')->pluck('month')->all());
    }

    public function test_the_role_is_the_one_held_when_the_month_ended(): void
    {
        $this->startInFebruary();
        $this->expensesOf(self::MONTH);
        $user = $this->person(SystemRole::WarehouseWorker, 'باسم', ['created_at' => '2027-02-01 09:00:00']);
        $this->travelTo('2027-02-28 21:30:00');
        $this->close();

        $user->syncRoles([SystemRole::Accounting->value]);
        $this->travelTo('2027-03-10 09:00:00');
        $this->close();

        // Without the rating that the new role needs.
        $this->assertTrue(MonthClosing::isClosed(self::MONTH));
        $this->assertSame(SystemRole::WarehouseWorker, MonthlyScore::query()->where('month', self::MONTH)->sole()->role_key);
    }

    public function test_the_customers_are_compared_by_what_they_kept(): void
    {
        $this->startInFebruary();
        $this->expensesOf(self::MONTH);
        [$large, $often, $gaveAllBack, $cancelled] = Customer::factory()->count(4)->create();
        $line = $this->delivery(['customer_id' => $large->id], 13);
        CustomerReturn::factory()->create(['delivery_line_id' => $line->id, 'quantity' => 3, 'status' => ReturnStatus::Restocked]);
        CustomerReturn::factory()->create(['delivery_line_id' => $line->id, 'quantity' => 4, 'status' => ReturnStatus::Rejected]);
        $this->delivery(['customer_id' => $often->id], 1);
        $this->delivery(['customer_id' => $often->id], 3);
        $returned = $this->delivery(['customer_id' => $gaveAllBack->id], 50);
        CustomerReturn::factory()->create(['delivery_line_id' => $returned->id, 'quantity' => 50, 'status' => ReturnStatus::Restocked]);
        $this->delivery(['customer_id' => $cancelled->id, 'status' => DeliveryStatus::Cancelled], 50);
        $this->delivery(['customer_id' => $cancelled->id, 'delivered_at' => '2027-02-28 21:00:00'], 50);

        $this->close();

        // 50 + 30/2 + 20/2, and 50×4/10 + 30 + 20.
        $this->assertSame([[$large->id, 10, 1, 1, '75.00'], [$often->id, 4, 2, 2, '70.00']], MonthlyCustomerScore::query()->orderBy('customer_id')->get()
            ->map(fn (MonthlyCustomerScore $score): array => [$score->customer_id, $score->quantity, $score->deliveries_count, $score->items_count, $score->total])->all());
    }

    public function test_what_writes_to_a_month_holds_it_before_reading_anything(): void
    {
        $accountant = $this->person(SystemRole::Accounting, 'هبة');
        $deduction = Deduction::factory()->create(['month' => self::MONTH, 'user_id' => $accountant->id]);
        $line = ['category_id' => $this->transport()->id];
        $actions = [
            fn () => app(CloseMonth::class)->handle(self::MONTH),
            fn () => app(SaveManualRating::class)->handle($this->executive, $accountant->id, self::MONTH, RatingScale::Good, null),
            fn () => app(SaveDeduction::class)->create($this->executive, ['user_id' => $accountant->id, 'month' => self::MONTH, 'amount' => '5.00', 'source' => 'OTHER', 'reason' => 'تأخر']),
            fn () => app(SaveDeduction::class)->reverse($this->executive, $deduction, 'خطأ'),
            fn () => app(SaveMonthBudget::class)->budgets(self::MONTH, [[...$line, 'budget' => '500.00']]),
            fn () => app(SaveMonthBudget::class)->expenses($this->executive, self::MONTH, [[...$line, 'actual' => '450.00']]),
        ];

        foreach ($actions as $action) {
            $this->assertStringStartsWith('insert into `month_closings`', $this->firstQueryOf($action));
        }
    }

    public function test_the_executive_is_reminded_of_the_missing_ratings(): void
    {
        $this->startInFebruary();
        $this->expensesOf(self::MONTH);
        $accountant = $this->person(SystemRole::Accounting, 'هبة', ['created_at' => '2027-02-01 09:00:00']);

        foreach (['2027-03-01' => 1, '2027-03-02' => 1, '2027-03-06' => 1, '2027-03-07' => 2, '2027-03-08' => 3] as $date => $times) {
            $this->travelTo("{$date} 05:00:00");
            $this->close();
            $this->remind();
            $this->remind();
            Notification::assertSentToTimes($this->executive, UserNotification::class, $times);
        }

        $told = Notification::sent($this->executive, UserNotification::class)->last();
        $this->assertSame([NotificationType::MonthClosingWaiting, '2027-02 · تقييمات يدوية ناقصة: 1'], [$told?->type, $told?->body]);

        ManualRating::factory()->create(['user_id' => $accountant->id, 'month' => self::MONTH]);
        $this->travelTo('2027-03-09 05:00:00');
        $this->remind();
        Notification::assertSentToTimes($this->executive, UserNotification::class, 3);
    }

    public function test_a_month_waits_for_the_expenses_entered_once_it_is_over(): void
    {
        $this->startInFebruary();
        // An hour before the month is over in Damascus.
        $expense = $this->expensesOf(self::MONTH, '2027-02-28 20:59:59');
        $this->close();
        $this->assertFalse(MonthClosing::isClosed(self::MONTH));

        $expense->update(['entered_at' => '2027-02-28 21:00:00']);
        $this->close();
        $this->assertTrue(MonthClosing::isClosed(self::MONTH));
        $this->assertSame(['0.00', '450.00'], Expense::query()->where('is_final', true)->orderBy('expense_category_id')->pluck('amount')->all());
    }

    public function test_a_category_added_later_or_not_active_holds_no_month(): void
    {
        $this->startInFebruary();
        $this->expensesOf(self::MONTH);
        ExpenseCategory::factory()->create(['first_month' => '2027-03']);
        ExpenseCategory::factory()->create(['first_month' => '2027-01', 'is_active' => false]);

        $this->close();

        $this->assertTrue(MonthClosing::isClosed(self::MONTH));
    }

    public function test_everyone_is_reminded_of_what_they_enter_themselves(): void
    {
        $this->startInFebruary();
        $accountant = $this->person(SystemRole::Accounting, 'هبة', ['created_at' => '2027-02-01 09:00:00']);
        $this->travelTo('2027-03-01 05:00:00');
        $this->close();
        $this->remind();
        $this->remind();

        $this->assertSame(['2027-02 · مصاريف ناقصة: 1'], Notification::sent($accountant, UserNotification::class)->pluck('body')->all());
        $this->assertSame(['2027-02 · تقييمات يدوية ناقصة: 1'], Notification::sent($this->executive, UserNotification::class)->pluck('body')->all());

        $accountant->givePermissionTo(ManualRating::RATE);
        $this->travelTo('2027-03-07 05:00:00');
        $this->remind();
        $this->assertSame('2027-02 · تقييمات يدوية ناقصة: 1 · مصاريف ناقصة: 1', Notification::sent($accountant, UserNotification::class)->pluck('body')->last());

        $this->expensesOf(self::MONTH);
        $this->travelTo('2027-03-08 05:00:00');
        $this->remind();
        $this->assertSame('2027-02 · تقييمات يدوية ناقصة: 1', Notification::sent($accountant, UserNotification::class)->pluck('body')->last());
    }

    public function test_the_items_below_their_minimum_are_noted_for_every_day(): void
    {
        $batch = Batch::factory()->create(['item_id' => Item::factory()->create(['min_stock' => 10])->id]);
        StockMovement::query()->create([
            'batch_id' => $batch->id, 'quantity' => 10, 'to_location_id' => Location::factory()->create()->id, 'kind' => 'RECEIPT', 'ref_type' => 'stock_receipt',
            'ref_id' => 1, 'user_id' => $this->executive->id, 'occurred_at' => '2027-03-08 21:00:00', 'received_at' => '2027-03-08 21:00:00',
        ]);
        $this->travelTo('2027-03-07 21:10:00');
        app()->call([new RecordLowStock, 'handle']);
        $this->assertSame(['2027-03-07' => 1], DB::table('low_stock_days')->pluck('items_count', 'date')->all());

        // The run of the 9th was missed.
        $this->travelTo('2027-03-09 21:10:00');
        app()->call([new RecordLowStock, 'handle']);
        app()->call([new RecordLowStock, 'handle']);
        $this->assertSame(['2027-03-07' => 1, '2027-03-08' => 1, '2027-03-09' => 0], DB::table('low_stock_days')->orderBy('date')->pluck('items_count', 'date')->all());
    }

    public function test_they_run_after_midnight_in_damascus(): void
    {
        $events = collect(app(Schedule::class)->events())->keyBy(fn (Event $event): string => (string) $event->description);

        $this->assertSame(['10 0 * * *', 'Asia/Damascus'], [$events['RecordLowStock']->expression, $events['RecordLowStock']->timezone]);
        $this->assertSame(['30 0 * * *', 'Asia/Damascus'], [$events['CloseMonths']->expression, $events['CloseMonths']->timezone]);
        $this->assertContains(MonthClosingWaitingAlert::class, config()->array('alerts.daily'));
    }

    /**
     * No account before February, so that it is the first month to close.
     */
    private function startInFebruary(): void
    {
        User::query()->update(['created_at' => '2027-02-01 08:00:00']);
    }

    private function close(): void
    {
        app()->call([new CloseMonths, 'handle']);
    }

    private function remind(): void
    {
        app()->call([new SendScheduledAlert(MonthClosingWaitingAlert::class), 'handle']);
    }

    private function firstQueryOf(Closure $action): string
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $action();

        return DB::getQueryLog()[0]['query'];
    }

    private function assertTold(User $user, NotificationType $type, int $refId): void
    {
        $this->assertSame([[$type, self::MONTH, $refId]], Notification::sent($user, UserNotification::class)
            ->map(fn (UserNotification $sent): array => [$sent->type, $sent->body, $sent->refId])->all());
    }
}
