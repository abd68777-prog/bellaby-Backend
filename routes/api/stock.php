<?php

use App\Http\Controllers\NotImplementedController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/locations', NotImplementedController::class);
    Route::post('/locations', NotImplementedController::class)->middleware('permission:locations.manage');
    Route::get('/stock/balances', NotImplementedController::class)->middleware('permission:stock.view,sample_stock.view,agent_stock.view,batches.view');
    Route::get('/stock/discrepancies', NotImplementedController::class)->middleware('permission:flags.view,stock.view');
    Route::get('/stock/expiry-alerts', NotImplementedController::class)->middleware('permission:stock.view,agent_stock.view');
    Route::get('/stock/low-stock', NotImplementedController::class)->middleware('permission:stock.view');
    Route::get('/stock/movements', NotImplementedController::class)->middleware('permission:stock_movements.view');
    Route::get('/stock-receipts', NotImplementedController::class)->middleware('permission:stock.receive');
    Route::post('/stock-receipts', NotImplementedController::class)->middleware(['permission:stock.receive', 'idempotent']);
    Route::get('/stock-receipts/{id}', NotImplementedController::class)->middleware('permission:stock.receive');
    Route::post('/stock-receipts/{id}/reverse', NotImplementedController::class)->middleware('permission:stock_receipts.reverse');
});

Route::middleware('auth:clerk,rep')->group(function (): void {
    Route::get('/stock/fefo-suggestion', NotImplementedController::class)->middleware('permission:transfers.create,deliveries.create');
});
