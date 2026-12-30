<?php

namespace App\Support\Expenses;

use App\Enums\ExpenseKind;
use App\Http\Resources\ExpenseCategoryResource;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\MonthClosing;
use App\Models\Visit;
use App\Support\BusinessCalendar;
use App\Support\Dashboards\Target;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;

/**
 * What a month cost beside what it was allowed to. A closed month keeps the
 * categories and the amounts it was closed with.
 */
final readonly class MonthBudget
{
    public function __construct(private BusinessCalendar $calendar) {}

    /**
     * @return array<string, mixed> The contract's `Budget`.
     */
    public function of(string $month): array
    {
        $isClosed = MonthClosing::isClosed($month);
        $expenses = $this->expenses($month);
        $budgets = Budget::query()->where('month', $month)->get()->keyBy('expense_category_id');
        $lines = [];
        $allowed = $spent = [];

        foreach ($isClosed ? $this->closedWith($expenses) : $this->categories($month) as $category) {
            $expense = $expenses->get($category->id);
            $budget = $budgets->get($category->id)?->amount;
            $budget = $budget === null ? null : Money::of($budget);
            $actual = match (true) {
                ! $isClosed && $category->kind === ExpenseKind::Computed => $this->samplesCost($month),
                $expense === null => null,
                default => Money::of($expense->amount),
            };

            $lines[] = [
                'category' => new ExpenseCategoryResource($category),
                'budget' => $budget,
                'actual' => $actual,
                'ratio_pct' => $this->ratio($actual, $budget),
                'actual_entered_by' => $expense?->enterer?->only(['id', 'name']),
                'actual_entered_at' => $expense?->entered_at,
            ];
            $allowed[] = $budget ?? Money::of(0);
            $spent[] = $actual ?? Money::of(0);
        }

        $totalBudget = Money::sum($allowed);
        $totalActual = Money::sum($spent);

        return [
            'month' => $month,
            'lines' => $lines,
            'total_budget' => $totalBudget,
            'total_actual' => $totalActual,
            'total_ratio_pct' => $this->ratio($totalActual, $totalBudget),
            'locked' => $isClosed,
        ];
    }

    /**
     * What the accountant must still enter. An amount entered before the month
     * was over is not the whole of it, so it must be saved again.
     *
     * @return Collection<int, ExpenseCategory>
     */
    public function missing(string $month): Collection
    {
        if (MonthClosing::isClosed($month)) {
            return new Collection;
        }

        $entered = Expense::query()
            ->where('month', $month)
            ->where('entered_at', '>=', $this->calendar->endOfMonth($month))
            ->pluck('expense_category_id');

        return $this->categories($month)
            ->filter(fn (ExpenseCategory $category): bool => $category->kind === ExpenseKind::Entered && ! $entered->contains($category->id))
            ->values();
    }

    /**
     * Keeps what the month is closed with. Call it while the month is held,
     * and before it is marked as closed.
     */
    public function keep(string $month): void
    {
        foreach ($this->categories($month) as $category) {
            $expense = Expense::query()->firstOrNew(['month' => $month, 'expense_category_id' => $category->id]);

            if ($category->kind === ExpenseKind::Computed) {
                $expense->amount = (string) $this->samplesCost($month);
            }

            $expense->fill(['is_final' => true])->save();
        }
    }

    /**
     * The categories that a month which is not closed has.
     *
     * @return Collection<int, ExpenseCategory>
     */
    public function categories(string $month): Collection
    {
        return ExpenseCategory::query()->inMonth($month)->orderBy('id')->get();
    }

    /**
     * @return Collection<int, Expense> By category.
     */
    private function expenses(string $month): Collection
    {
        return Expense::query()->where('month', $month)->with(['enterer', 'category'])->orderBy('expense_category_id')->get()->keyBy('expense_category_id');
    }

    /**
     * @param  Collection<int, Expense>  $expenses
     * @return list<ExpenseCategory>
     */
    private function closedWith(Collection $expenses): array
    {
        return array_values($expenses->where('is_final', true)->map(fn (Expense $expense): ExpenseCategory => $expense->category)->all());
    }

    /**
     * What was handed out on the visits of the month, at the cost copied then.
     * An item that had no cost adds nothing.
     */
    private function samplesCost(string $month): Money
    {
        $cost = Visit::query()
            ->counted()
            ->join('visit_items', 'visit_items.visit_id', '=', 'visits.id')
            ->whereNotNull('visits.ended_at')
            ->where('visits.started_at', '>=', $this->calendar->startOfMonth($month))
            ->where('visits.started_at', '<', $this->calendar->endOfMonth($month))
            ->selectRaw('COALESCE(SUM(visit_items.quantity * visit_items.unit_cost), 0) as cost')
            ->value('cost');

        return Money::of((string) $cost);
    }

    /**
     * Null without a budget, or with one of zero.
     */
    private function ratio(?Money $actual, ?Money $budget): ?float
    {
        return Target::of($budget?->toChartValue(), $actual?->toChartValue())['achievement_pct'];
    }
}
