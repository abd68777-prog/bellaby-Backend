<?php

namespace Tests\Feature\Http\Controllers\Expenses;

use App\Actions\CloseMonth;
use App\Enums\AuditAction;
use App\Enums\SystemRole;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ManualRating;
use App\Models\MonthClosing;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitItem;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Http\Controllers\Scoring\ScoringTestCase;

class BudgetControllerTest extends ScoringTestCase
{
    private const string BUDGET = '/api/v1/budgets/'.self::MONTH;

    private const string EXPENSES = '/api/v1/expenses/'.self::MONTH;

    private User $accountant;

    private int $samples;

    private int $transport;

    protected function setUp(): void
    {
        parent::setUp();

        $this->accountant = $this->person(SystemRole::Accounting, 'هبة');
        $this->samples = ExpenseCategory::query()->where('system_key', 'SAMPLES')->sole()->id;
        $this->transport = $this->transport()->id;
    }

    public function test_the_routes_are_closed_to_others(): void
    {
        $budget = ['lines' => [['category_id' => $this->transport, 'budget' => '5.00']]];
        $expense = ['lines' => [['category_id' => $this->transport, 'actual' => '5.00']]];
        $this->putJson(self::EXPENSES, $expense)->assertForbidden();

        $this->signIn($this->accountant);
        $this->getJson(self::BUDGET)->assertOk();
        $this->putJson(self::BUDGET, $budget)->assertForbidden();

        $this->signIn($this->person(SystemRole::SalesManager, 'ليث'));
        $this->getJson(self::BUDGET)->assertForbidden();

        Auth::forgetGuards();
        $this->getJson(self::BUDGET)->assertUnauthorized();
        $this->putJson(self::BUDGET, $budget)->assertUnauthorized();
        $this->putJson(self::EXPENSES, $expense)->assertUnauthorized();
    }

    public function test_the_example_of_the_requirements(): void
    {
        $this->handOut(80, '10.00');
        $this->putJson(self::BUDGET, ['lines' => [
            ['category_id' => $this->samples, 'budget' => '1000.00'],
            ['category_id' => $this->transport, 'budget' => '500.00'],
        ]])->assertOk()->assertJsonPath('data.lines.1.actual', null)->assertJsonPath('data.lines.1.ratio_pct', null);

        $this->signIn($this->accountant);
        $data = $this->putJson(self::EXPENSES, ['lines' => [['category_id' => $this->transport, 'actual' => '450.00']]])->assertOk()->json('data');

        $this->assertEquals([['1000.00', '800.00', 80], ['500.00', '450.00', 90]], array_map(
            fn (array $line): array => [$line['budget'], $line['actual'], $line['ratio_pct']],
            $data['lines'],
        ));
        $this->assertEquals(['1500.00', '1250.00', 83.33, false], [$data['total_budget'], $data['total_actual'], $data['total_ratio_pct'], $data['locked']]);
        $this->assertSame([null, ['id' => $this->accountant->id, 'name' => 'هبة']], array_column($data['lines'], 'actual_entered_by'));
        $this->assertSame([null, '2027-03-10T09:00:00.000000Z'], array_column($data['lines'], 'actual_entered_at'));
        $this->signIn($this->executive);
        $this->getJson('/api/v1/dashboard/executive?month='.self::MONTH)->assertOk()->assertJsonPath('data.expenses', $data);
    }

    public function test_only_what_was_handed_out_in_the_month_and_counts_is_a_cost(): void
    {
        $this->handOut(3, '2.50');
        $this->handOut(100, '1.00', ['verification_status' => 'REJECTED']);
        $this->handOut(100, '1.00', ['ended_at' => null]);
        $this->handOut(100, null);
        // The first and the last moments of the month in Damascus, and those beside them.
        $this->handOut(1, '10.00', ['started_at' => '2027-01-31 21:00:00']);
        $this->handOut(1, '20.00', ['started_at' => '2027-02-28 20:59:59']);
        $this->handOut(100, '1.00', ['started_at' => '2027-01-31 20:59:59']);
        $this->handOut(100, '1.00', ['started_at' => '2027-02-28 21:00:00']);

        $this->getJson(self::BUDGET)->assertOk()->assertJsonPath('data.lines.0.actual', '37.50');
    }

    public function test_a_budget_changes_alone_and_can_be_emptied(): void
    {
        $line = fn (?string $budget): array => ['lines' => [['category_id' => $this->transport, 'budget' => $budget]]];
        Budget::factory()->create(['month' => self::MONTH, 'expense_category_id' => $this->samples, 'amount' => '100.00']);

        $this->putJson(self::BUDGET, $line(null))->assertOk();
        $this->assertDatabaseCount('audit_logs', 0);
        $this->putJson(self::BUDGET, $line('0.00'))->assertOk()->assertJsonPath('data.lines.*.budget', ['100.00', '0.00'])->assertJsonPath('data.lines.1.ratio_pct', null);
        $this->putJson(self::BUDGET, $line('70.00'))->assertOk()->assertJsonPath('data.total_budget', '170.00');
        $this->putJson(self::BUDGET, $line('70.00'))->assertOk();
        $this->putJson(self::BUDGET, $line(null))->assertOk()->assertJsonPath('data.lines.*.budget', ['100.00', null]);

        $this->assertSame([['0.00'], ['70.00'], [null]], AuditLog::query()->where('action', AuditAction::BudgetUpdate)->orderBy('id')->get()
            ->map(fn (AuditLog $log): array => [$log->after['budget'] ?? null])->all());
    }

    public function test_a_budget_is_set_for_a_month_to_come_and_an_expense_is_not(): void
    {
        $this->putJson('/api/v1/budgets/2027-06', ['lines' => [['category_id' => $this->transport, 'budget' => '70.00']]])->assertOk()->assertJsonPath('data.total_budget', '70.00');
        $this->getJson('/api/v1/budgets/2027-06')->assertOk();
        $this->getJson('/api/v1/budgets/2027-13')->assertNotFound();
        $this->putJson('/api/v1/budgets/2027-13')->assertNotFound();

        $this->signIn($this->accountant);
        $expense = ['lines' => [['category_id' => $this->transport, 'actual' => '70.00']]];
        $this->putJson('/api/v1/expenses/2027-04', $expense)->assertUnprocessable()->assertJsonPath('code', 'month_in_future');
        $this->putJson('/api/v1/expenses/2027-13', $expense)->assertNotFound();
        $this->putJson('/api/v1/expenses/2027-03', $expense)->assertOk();
    }

    public function test_an_expense_entered_during_the_month_is_saved_again_once_it_is_over(): void
    {
        $this->signIn($this->accountant);
        $enter = fn () => $this->putJson(self::EXPENSES, ['lines' => [['category_id' => $this->transport, 'actual' => '0.00']]])->assertOk()->assertJsonPath('data.lines.1.actual', '0.00');
        $missing = fn () => $this->getJson('/api/v1/month-closings/'.self::MONTH)->assertOk()->json('data.missing_expenses');

        $this->travelTo('2027-02-20 09:00:00');
        $enter();
        $this->assertSame([['category_id' => $this->transport, 'name' => 'المواصلات']], $missing());

        $this->travelTo('2027-03-01 09:00:00');
        $this->getJson('/api/v1/dashboard/summary?month='.self::MONTH)->assertOk()->assertJsonPath('data.missing_expenses_count', 1);
        $enter();
        $this->assertSame([], $missing());
        $this->getJson('/api/v1/dashboard/summary?month='.self::MONTH)->assertOk()->assertJsonPath('data.missing_expenses_count', 0);
        $this->assertSame(2, AuditLog::query()->where('action', AuditAction::ExpenseUpdate)->count());
    }

    public function test_a_category_put_aside_leaves_the_open_month_and_comes_back_with_its_amounts(): void
    {
        $rent = ExpenseCategory::factory()->create();
        Budget::factory()->create(['month' => self::MONTH, 'expense_category_id' => $rent->id, 'amount' => '200.00']);
        Expense::factory()->create(['month' => self::MONTH, 'expense_category_id' => $rent->id, 'amount' => '150.00']);
        $line = ['lines' => [['category_id' => $rent->id, 'budget' => '1.00']]];

        $this->getJson(self::BUDGET)->assertOk()->assertJsonPath('data.total_actual', '150.00');
        $rent->update(['is_active' => false]);
        $this->getJson(self::BUDGET)->assertOk()->assertJsonCount(2, 'data.lines')->assertJsonPath('data.total_actual', '0.00')->assertJsonPath('data.total_budget', '0.00');
        $this->putJson(self::BUDGET, $line)->assertUnprocessable()->assertJsonValidationErrors('lines.0.budget');
        $rent->update(['is_active' => true]);
        $this->getJson(self::BUDGET)->assertOk()->assertJsonPath('data.total_actual', '150.00')->assertJsonPath('data.total_budget', '200.00');
    }

    public function test_a_closed_month_keeps_its_categories_and_amounts(): void
    {
        $visit = $this->handOut(4, '10.00');
        $rent = ExpenseCategory::factory()->create(['name' => 'إيجار']);
        $aside = ExpenseCategory::factory()->create(['is_active' => false]);
        $this->expensesOf(self::MONTH);
        Expense::factory()->create(['month' => self::MONTH, 'expense_category_id' => $rent->id, 'amount' => '150.00']);
        Expense::factory()->create(['month' => self::MONTH, 'expense_category_id' => $aside->id, 'amount' => '99.00']);
        ManualRating::factory()->create(['month' => self::MONTH, 'user_id' => $this->accountant->id]);
        $this->assertTrue(app(CloseMonth::class)->handle(self::MONTH));

        $visit->update(['verification_status' => 'REJECTED']);
        $this->handOut(100, '1.00');
        $rent->update(['is_active' => false]);
        $aside->update(['is_active' => true]);

        $this->getJson(self::BUDGET)->assertOk()
            ->assertJsonPath('data.locked', true)
            ->assertJsonPath('data.lines.*.actual', ['40.00', '450.00', '150.00'])
            ->assertJsonPath('data.total_actual', '640.00');
        $this->putJson(self::BUDGET, ['lines' => [['category_id' => $this->transport, 'budget' => '1.00']]])->assertConflict()->assertJsonPath('code', 'month_closed');
        $this->signIn($this->accountant);
        $this->putJson(self::EXPENSES, ['lines' => [['category_id' => $this->transport, 'actual' => '1.00']]])->assertConflict()->assertJsonPath('code', 'month_closed');
        $this->assertTrue(MonthClosing::isClosed(self::MONTH));
    }

    public function test_a_line_that_is_not_entered_refuses_them_all(): void
    {
        $this->signIn($this->accountant);
        $later = ExpenseCategory::factory()->create(['first_month' => '2027-03'])->id;

        $response = $this->putJson(self::EXPENSES, ['lines' => [
            ['category_id' => $this->transport, 'actual' => '5.00'],
            ['category_id' => $this->samples, 'actual' => '5.00'],
            ['category_id' => $later, 'actual' => '5.00'],
            ['category_id' => 999999, 'actual' => '5.00'],
        ]])->assertUnprocessable()->assertJsonMissingPath('errors.lines.0.actual');

        $this->assertSame(['lines.1.actual', 'lines.2.actual', 'lines.3.actual'], array_keys($response->json('errors')));
        $this->assertStringContainsString("category_id: {$this->samples}", $response->json('errors')['lines.1.actual'][0]);
        $this->assertDatabaseCount('expenses', 0);
    }

    /**
     * @param  array<string, mixed>  $line
     */
    #[DataProvider('invalidAmounts')]
    public function test_an_amount_is_a_dollar_amount(array $line): void
    {
        $this->signIn($this->accountant);

        $errors = $this->putJson(self::EXPENSES, ['lines' => [['category_id' => $this->transport, ...$line]]])->assertUnprocessable()->json('errors');

        $this->assertStringContainsString("category_id: {$this->transport}", $errors['lines.0.actual'][0]);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidAmounts(): array
    {
        return [
            'missing' => [[]],
            'null' => [['actual' => null]],
            'negative' => [['actual' => '-5.00']],
            'a number' => [['actual' => 5]],
            'without cents' => [['actual' => '5']],
        ];
    }

    public function test_the_lines_are_needed_and_each_category_once(): void
    {
        $line = ['category_id' => $this->transport, 'budget' => '5.00'];

        $this->putJson(self::BUDGET, ['lines' => []])->assertUnprocessable()->assertJsonValidationErrors('lines');
        $this->putJson(self::BUDGET, ['lines' => [$line, $line]])->assertUnprocessable()->assertJsonValidationErrors('lines.1.category_id');
        $this->putJson(self::BUDGET, ['lines' => [['category_id' => $this->transport]]])->assertUnprocessable()->assertJsonValidationErrors('lines.0.budget');
        $this->putJson(self::BUDGET, ['lines' => ['x']])->assertUnprocessable()->assertJsonValidationErrors('lines.0.category_id');
    }

    /**
     * @param  array<string, mixed>  $attributes  Of the visit.
     */
    private function handOut(int $quantity, ?string $cost, array $attributes = []): Visit
    {
        $visit = Visit::factory()->create([
            'started_at' => '2027-02-10 08:00:00',
            'ended_at' => '2027-03-01 08:00:00',
            'verification_status' => 'OK',
            ...$attributes,
        ]);
        VisitItem::factory()->create(['visit_id' => $visit->id, 'quantity' => $quantity, 'unit_cost' => $cost]);

        return $visit;
    }
}
