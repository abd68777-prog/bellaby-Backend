<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\ErrorCode;
use App\Enums\ExpenseKind;
use App\Exceptions\ApiException;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\MonthClosing;
use App\Models\User;
use App\Support\Expenses\MonthBudget;
use Illuminate\Support\Facades\DB;

/**
 * Saves what the categories may cost in a month, and what they did. Only the
 * lines that are sent, all of them or none, until the month is closed.
 */
final readonly class SaveMonthBudget
{
    public function __construct(private MonthBudget $months) {}

    /**
     * @param  list<array{category_id: int|string, budget: ?string}>  $lines
     *
     * @throws ApiException
     */
    public function budgets(string $month, array $lines): void
    {
        DB::transaction(function () use ($month, $lines): void {
            $this->hold($month);
            $this->ensureInMonth($month, $lines, 'budget');

            foreach ($lines as $line) {
                $budget = Budget::query()->firstOrNew(['month' => $month, 'expense_category_id' => $line['category_id']]);
                $before = $budget->exists ? $budget->auditSnapshot() : [];
                $budget->amount = $line['budget'];

                // Emptying what was never set changes nothing.
                if ($budget->isDirty('amount') && ($budget->exists || $budget->amount !== null)) {
                    $budget->save();
                    $budget->recordAudit(AuditAction::BudgetUpdate, $before, $budget->auditSnapshot());
                }
            }
        });
    }

    /**
     * Saving the same amount again confirms it, once the month is over.
     *
     * @param  list<array{category_id: int|string, actual: string}>  $lines
     *
     * @throws ApiException
     */
    public function expenses(User $user, string $month, array $lines): void
    {
        DB::transaction(function () use ($user, $month, $lines): void {
            $this->hold($month);
            $this->ensureInMonth($month, $lines, 'actual', ExpenseKind::Entered);

            foreach ($lines as $line) {
                $expense = Expense::query()->firstOrNew(['month' => $month, 'expense_category_id' => $line['category_id']]);
                $before = $expense->exists ? $expense->auditSnapshot() : [];
                $expense->fill(['amount' => $line['actual'], 'entered_by' => $user->id, 'entered_at' => now()])->save();
                $expense->recordAudit(AuditAction::ExpenseUpdate, $before, $expense->auditSnapshot());
            }
        });
    }

    private function hold(string $month): void
    {
        if (MonthClosing::lock($month)->closed_at !== null) {
            throw new ApiException(ErrorCode::MonthClosed);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function ensureInMonth(string $month, array $lines, string $field, ?ExpenseKind $kind = null): void
    {
        $allowed = $this->months->categories($month)
            ->filter(fn (ExpenseCategory $category): bool => $kind === null || $category->kind === $kind)
            ->modelKeys();
        $errors = [];

        foreach ($lines as $index => $line) {
            if (! in_array((int) $line['category_id'], $allowed, true)) {
                $errors["lines.{$index}.{$field}"] = [__("validation.expense_category_not_in_{$field}", ['id' => $line['category_id']])];
            }
        }

        if ($errors !== []) {
            throw new ApiException(ErrorCode::ValidationFailed, $errors);
        }
    }
}
