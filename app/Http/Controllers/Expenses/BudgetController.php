<?php

namespace App\Http\Controllers\Expenses;

use App\Actions\SaveMonthBudget;
use App\Http\Controllers\Controller;
use App\Http\Requests\Expenses\SaveBudgetRequest;
use App\Http\Requests\Expenses\SaveExpensesRequest;
use App\Models\User;
use App\Support\Expenses\MonthBudget;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/**
 * What a month may cost and what it did. Every answer is the whole month.
 */
class BudgetController extends Controller
{
    public function __construct(private readonly MonthBudget $months) {}

    public function show(string $month): JsonResponse
    {
        return new JsonResponse(['data' => $this->months->of($month)]);
    }

    public function update(SaveBudgetRequest $request, string $month, SaveMonthBudget $saveMonthBudget): JsonResponse
    {
        $saveMonthBudget->budgets($month, $request->validated('lines'));

        return $this->show($month);
    }

    public function enter(SaveExpensesRequest $request, string $month, SaveMonthBudget $saveMonthBudget, #[CurrentUser] User $user): JsonResponse
    {
        $saveMonthBudget->expenses($user, $month, $request->validated('lines'));

        return $this->show($month);
    }
}
