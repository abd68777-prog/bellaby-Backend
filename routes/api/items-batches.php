<?php

use App\Http\Controllers\NotImplementedController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/batches', NotImplementedController::class)->middleware('permission:batches.view');
    Route::get('/batches/{id}', NotImplementedController::class)->middleware('permission:batches.view');
    Route::get('/batches/{id}/recall-trace', NotImplementedController::class)->middleware('permission:batches.view');
    Route::post('/batches/{id}/suspend', NotImplementedController::class)->middleware('permission:batches.suspend');
    Route::post('/batches/{id}/unsuspend', NotImplementedController::class)->middleware('permission:batches.unsuspend');
    Route::post('/items', NotImplementedController::class)->middleware('permission:items.manage');
    Route::get('/items/{id}', NotImplementedController::class);
    Route::patch('/items/{id}', NotImplementedController::class)->middleware('permission:items.manage');
    Route::get('/items/{id}/prices', NotImplementedController::class)->middleware('permission:items.manage,prices.manage');
    Route::post('/items/{id}/prices', NotImplementedController::class)->middleware('permission:prices.manage');
    Route::delete('/items/{id}/prices/{price_id}', NotImplementedController::class)->middleware('permission:prices.manage');
    Route::get('/items/{id}/unit-costs', NotImplementedController::class)->middleware('permission:items.manage,prices.manage,budgets.manage');
    Route::post('/items/{id}/unit-costs', NotImplementedController::class)->middleware('permission:prices.manage');
    Route::get('/recalls', NotImplementedController::class)->middleware('permission:batches.view');
});

Route::middleware('auth:clerk,rep')->group(function (): void {
    Route::get('/items', NotImplementedController::class);
});
