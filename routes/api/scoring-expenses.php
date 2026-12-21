<?php

use App\Http\Controllers\NotImplementedController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/budgets/{month}', NotImplementedController::class)->middleware('permission:budgets.manage,expenses.enter,dashboard.executive');
    Route::put('/budgets/{month}', NotImplementedController::class)->middleware('permission:budgets.manage');
    Route::get('/expense-categories', NotImplementedController::class)->middleware('permission:budgets.manage,expenses.enter');
    Route::post('/expense-categories', NotImplementedController::class)->middleware('permission:budgets.manage');
    Route::patch('/expense-categories/{id}', NotImplementedController::class)->middleware('permission:budgets.manage');
    Route::put('/expenses/{month}', NotImplementedController::class)->middleware('permission:expenses.enter');
    Route::put('/manual-ratings', NotImplementedController::class)->middleware('permission:ratings.manual');
    Route::get('/month-closings/{month}', NotImplementedController::class)->middleware('permission:month_closings.view');
    Route::get('/month-winners/{month}', NotImplementedController::class)->middleware('permission:month_winners.approve');
    Route::post('/month-winners/{month}/approve', NotImplementedController::class)->middleware('permission:month_winners.approve');
    Route::get('/scores', NotImplementedController::class)->middleware('permission:scores.view,attendance.view,ratings.manual');
});
