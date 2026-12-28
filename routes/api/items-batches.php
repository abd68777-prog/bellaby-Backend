<?php

use App\Http\Controllers\Items\BatchController;
use App\Http\Controllers\Items\ItemController;
use App\Http\Controllers\Items\ItemPriceController;
use App\Http\Controllers\Items\RecallController;
use App\Http\Controllers\Items\UnitCostController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/batches', [BatchController::class, 'index'])->middleware('permission:batches.view');
    Route::get('/batches/{id}', [BatchController::class, 'show'])->whereNumber('id')->middleware('permission:batches.view');
    Route::get('/batches/{id}/recall-trace', [BatchController::class, 'recallTrace'])->whereNumber('id')->middleware('permission:batches.view');
    Route::post('/batches/{id}/suspend', [BatchController::class, 'suspend'])->whereNumber('id')->middleware('permission:batches.suspend');
    Route::post('/batches/{id}/unsuspend', [BatchController::class, 'unsuspend'])->whereNumber('id')->middleware('permission:batches.unsuspend');
    Route::post('/items', [ItemController::class, 'store'])->middleware('permission:items.manage');
    Route::get('/items/{item}', [ItemController::class, 'show'])->whereNumber('item');
    Route::patch('/items/{item}', [ItemController::class, 'update'])->whereNumber('item')->middleware('permission:items.manage');
    Route::get('/items/{item}/prices', [ItemPriceController::class, 'index'])->whereNumber('item')->middleware('permission:items.manage,prices.manage');
    Route::post('/items/{item}/prices', [ItemPriceController::class, 'store'])->whereNumber('item')->middleware('permission:prices.manage');
    Route::delete('/items/{item}/prices/{price}', [ItemPriceController::class, 'destroy'])->whereNumber(['item', 'price'])->middleware('permission:prices.manage');
    Route::get('/items/{item}/unit-costs', [UnitCostController::class, 'index'])->whereNumber('item')->middleware('permission:items.manage,prices.manage,budgets.manage');
    Route::post('/items/{item}/unit-costs', [UnitCostController::class, 'store'])->whereNumber('item')->middleware('permission:prices.manage');
    Route::get('/recalls', [RecallController::class, 'index'])->middleware('permission:batches.view');
});

Route::middleware('auth:clerk,rep')->group(function (): void {
    Route::get('/items', [ItemController::class, 'index']);
});
