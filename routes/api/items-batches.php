<?php

use App\Http\Controllers\Items\ItemController;
use App\Http\Controllers\Items\ItemPriceController;
use App\Http\Controllers\Items\UnitCostController;
use App\Http\Controllers\NotImplementedController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/batches', NotImplementedController::class)->middleware('permission:batches.view');
    Route::get('/batches/{id}', NotImplementedController::class)->middleware('permission:batches.view');
    Route::get('/batches/{id}/recall-trace', NotImplementedController::class)->middleware('permission:batches.view');
    Route::post('/batches/{id}/suspend', NotImplementedController::class)->middleware('permission:batches.suspend');
    Route::post('/batches/{id}/unsuspend', NotImplementedController::class)->middleware('permission:batches.unsuspend');
    Route::post('/items', [ItemController::class, 'store'])->middleware('permission:items.manage');
    Route::get('/items/{item}', [ItemController::class, 'show'])->whereNumber('item');
    Route::patch('/items/{item}', [ItemController::class, 'update'])->whereNumber('item')->middleware('permission:items.manage');
    Route::get('/items/{item}/prices', [ItemPriceController::class, 'index'])->whereNumber('item')->middleware('permission:items.manage,prices.manage');
    Route::post('/items/{item}/prices', [ItemPriceController::class, 'store'])->whereNumber('item')->middleware('permission:prices.manage');
    Route::delete('/items/{item}/prices/{price}', [ItemPriceController::class, 'destroy'])->whereNumber(['item', 'price'])->middleware('permission:prices.manage');
    Route::get('/items/{item}/unit-costs', [UnitCostController::class, 'index'])->whereNumber('item')->middleware('permission:items.manage,prices.manage,budgets.manage');
    Route::post('/items/{item}/unit-costs', [UnitCostController::class, 'store'])->whereNumber('item')->middleware('permission:prices.manage');
    Route::get('/recalls', NotImplementedController::class)->middleware('permission:batches.view');
});

Route::middleware('auth:clerk,rep')->group(function (): void {
    Route::get('/items', [ItemController::class, 'index']);
});
