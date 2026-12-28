<?php

use App\Http\Controllers\Stock\BalanceController;
use App\Http\Controllers\Stock\DiscrepancyController;
use App\Http\Controllers\Stock\ExpiryAlertController;
use App\Http\Controllers\Stock\FefoController;
use App\Http\Controllers\Stock\LocationController;
use App\Http\Controllers\Stock\LowStockController;
use App\Http\Controllers\Stock\MovementController;
use App\Http\Controllers\Stock\StockReceiptController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/locations', [LocationController::class, 'index']);
    Route::post('/locations', [LocationController::class, 'store'])->middleware('permission:locations.manage');
    Route::get('/stock/balances', BalanceController::class)->middleware('permission:stock.view,sample_stock.view,agent_stock.view,batches.view');
    Route::get('/stock/discrepancies', DiscrepancyController::class)->middleware('permission:flags.view,stock.view');
    Route::get('/stock/expiry-alerts', ExpiryAlertController::class)->middleware('permission:stock.view,agent_stock.view');
    Route::get('/stock/low-stock', LowStockController::class)->middleware('permission:stock.view');
    Route::get('/stock/movements', MovementController::class)->middleware('permission:stock_movements.view');
    Route::get('/stock-receipts', [StockReceiptController::class, 'index'])->middleware('permission:stock.receive');
    Route::post('/stock-receipts', [StockReceiptController::class, 'store'])->middleware(['permission:stock.receive', 'idempotent']);
    Route::get('/stock-receipts/{id}', [StockReceiptController::class, 'show'])->whereNumber('id')->middleware('permission:stock.receive');
    Route::post('/stock-receipts/{id}/reverse', [StockReceiptController::class, 'reverse'])->whereNumber('id')->middleware('permission:stock_receipts.reverse');
});

Route::middleware('auth:clerk,rep')->group(function (): void {
    Route::get('/stock/fefo-suggestion', FefoController::class)->middleware('permission:transfers.create,deliveries.create');
});
