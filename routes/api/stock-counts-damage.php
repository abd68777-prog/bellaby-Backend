<?php

use App\Http\Controllers\NotImplementedController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/damage-reports', NotImplementedController::class)->middleware('permission:damage.view,damage.create,returns.decide');
    Route::post('/damage-reports', NotImplementedController::class)->middleware(['permission:damage.create', 'idempotent']);
    Route::get('/damage-reports/{id}', NotImplementedController::class)->middleware('permission:damage.view,damage.create,returns.decide');
    Route::post('/damage-reports/{id}/decision', NotImplementedController::class)->middleware('permission:returns.decide');
    Route::get('/stock-counts', NotImplementedController::class)->middleware('permission:stock_counts.create,stock_counts.count,stock_counts.approve');
    Route::post('/stock-counts', NotImplementedController::class)->middleware(['permission:stock_counts.create', 'idempotent']);
    Route::get('/stock-counts/{id}', NotImplementedController::class)->middleware('permission:stock_counts.create,stock_counts.count,stock_counts.approve');
    Route::post('/stock-counts/{id}/approve', NotImplementedController::class)->middleware('permission:stock_counts.approve');
    Route::post('/stock-counts/{id}/cancel', NotImplementedController::class)->middleware('permission:stock_counts.create');
    Route::post('/stock-counts/{id}/lines', NotImplementedController::class)->middleware('permission:stock_counts.count');
    Route::post('/stock-counts/{id}/return', NotImplementedController::class)->middleware('permission:stock_counts.approve');
    Route::post('/stock-counts/{id}/submit', NotImplementedController::class)->middleware('permission:stock_counts.count');
});
