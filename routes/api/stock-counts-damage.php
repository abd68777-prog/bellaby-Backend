<?php

use App\Http\Controllers\Stock\DamageReportController;
use App\Http\Controllers\Stock\StockCountController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/damage-reports', [DamageReportController::class, 'index'])->middleware('permission:damage.view,damage.create,returns.decide');
    Route::post('/damage-reports', [DamageReportController::class, 'store'])->middleware(['permission:damage.create', 'idempotent']);
    Route::get('/damage-reports/{id}', [DamageReportController::class, 'show'])->whereNumber('id')->middleware('permission:damage.view,damage.create,returns.decide');
    Route::post('/damage-reports/{id}/decision', [DamageReportController::class, 'decide'])->whereNumber('id')->middleware('permission:returns.decide');
    Route::get('/stock-counts', [StockCountController::class, 'index'])->middleware('permission:stock_counts.create,stock_counts.count,stock_counts.approve');
    Route::post('/stock-counts', [StockCountController::class, 'store'])->middleware(['permission:stock_counts.create', 'idempotent']);
    Route::get('/stock-counts/{id}', [StockCountController::class, 'show'])->whereNumber('id')->middleware('permission:stock_counts.create,stock_counts.count,stock_counts.approve');
    Route::post('/stock-counts/{id}/approve', [StockCountController::class, 'approve'])->whereNumber('id')->middleware('permission:stock_counts.approve');
    Route::post('/stock-counts/{id}/cancel', [StockCountController::class, 'cancel'])->whereNumber('id')->middleware('permission:stock_counts.create');
    Route::post('/stock-counts/{id}/lines', [StockCountController::class, 'storeLine'])->whereNumber('id')->middleware('permission:stock_counts.count');
    Route::post('/stock-counts/{id}/return', [StockCountController::class, 'sendBack'])->whereNumber('id')->middleware('permission:stock_counts.approve');
    Route::post('/stock-counts/{id}/submit', [StockCountController::class, 'submit'])->whereNumber('id')->middleware('permission:stock_counts.count');
});
