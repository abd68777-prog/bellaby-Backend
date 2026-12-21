<?php

use App\Http\Controllers\NotImplementedController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/agents', NotImplementedController::class)->middleware('permission:agents.view,agents.manage');
    Route::post('/agents', NotImplementedController::class)->middleware('permission:agents.manage');
    Route::get('/agents/{id}', NotImplementedController::class)->middleware('permission:agents.view,agents.manage');
    Route::patch('/agents/{id}', NotImplementedController::class)->middleware('permission:agents.manage');
    Route::get('/agents/{id}/overview', NotImplementedController::class)->middleware('permission:agents.view');
    Route::get('/customers', NotImplementedController::class)->middleware('permission:customers.view,customers.create');
    Route::post('/customers', NotImplementedController::class)->middleware('permission:customers.create');
    Route::get('/customers/link-suggestions', NotImplementedController::class)->middleware('permission:customers.create');
    Route::get('/customers/{id}', NotImplementedController::class)->middleware('permission:customers.view,customers.create');
    Route::patch('/customers/{id}', NotImplementedController::class)->middleware('permission:customers.create');
    Route::get('/deliveries', NotImplementedController::class)->middleware('permission:deliveries.create,deliveries.view,deliveries.approve');
    Route::post('/deliveries', NotImplementedController::class)->middleware(['permission:deliveries.create', 'idempotent']);
    Route::post('/deliveries/preview', NotImplementedController::class)->middleware('permission:deliveries.create');
    Route::get('/deliveries/{id}', NotImplementedController::class)->middleware('permission:deliveries.create,deliveries.view,deliveries.approve');
    Route::post('/deliveries/{id}/collect', NotImplementedController::class)->middleware('permission:deliveries.collect');
    Route::post('/deliveries/{id}/decision', NotImplementedController::class)->middleware('permission:deliveries.approve');
    Route::post('/deliveries/{id}/refer-dispute', NotImplementedController::class)->middleware('permission:disputes.refer');
    Route::post('/deliveries/{id}/request-approval', NotImplementedController::class)->middleware('permission:deliveries.collect');
    Route::get('/receivables', NotImplementedController::class)->middleware('permission:receivables.view,deliveries.collect');
});
