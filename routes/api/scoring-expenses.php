<?php

use App\Http\Controllers\Expenses\BudgetController;
use App\Http\Controllers\Expenses\ExpenseCategoryController;
use App\Http\Controllers\Scoring\MonthController;
use App\Http\Controllers\Scoring\ScoreController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    $month = '[0-9]{4}-(0[1-9]|1[0-2])';

    Route::get('/budgets/{month}', [BudgetController::class, 'show'])->where('month', $month)->middleware('permission:budgets.manage,expenses.enter,dashboard.executive');
    Route::put('/budgets/{month}', [BudgetController::class, 'update'])->where('month', $month)->middleware('permission:budgets.manage');
    Route::get('/expense-categories', [ExpenseCategoryController::class, 'index'])->middleware('permission:budgets.manage,expenses.enter');
    Route::post('/expense-categories', [ExpenseCategoryController::class, 'store'])->middleware('permission:budgets.manage');
    Route::patch('/expense-categories/{id}', [ExpenseCategoryController::class, 'update'])->whereNumber('id')->middleware('permission:budgets.manage');
    Route::put('/expenses/{month}', [BudgetController::class, 'enter'])->where('month', $month)->middleware('permission:expenses.enter');
    Route::put('/manual-ratings', [ScoreController::class, 'rate'])->middleware('permission:ratings.manual');
    Route::get('/month-closings/{month}', [MonthController::class, 'closing'])->where('month', $month)->middleware('permission:month_closings.view');
    Route::get('/month-winners/{month}', [MonthController::class, 'winners'])->where('month', $month)->middleware('permission:month_winners.approve');
    Route::post('/month-winners/{month}/approve', [MonthController::class, 'approve'])->where('month', $month)->middleware('permission:month_winners.approve');
    Route::get('/scores', [ScoreController::class, 'index'])->middleware('permission:scores.view,attendance.view,ratings.manual');
});
