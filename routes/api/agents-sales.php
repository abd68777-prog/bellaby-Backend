<?php

use App\Http\Controllers\Agents\AgentController;
use App\Http\Controllers\Agents\CustomerController;
use App\Http\Controllers\NotImplementedController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/agents', [AgentController::class, 'index'])->middleware('permission:agents.view,agents.manage');
    Route::post('/agents', [AgentController::class, 'store'])->middleware('permission:agents.manage');
    Route::get('/agents/{id}', [AgentController::class, 'show'])->whereNumber('id')->middleware('permission:agents.view,agents.manage');
    Route::patch('/agents/{id}', [AgentController::class, 'update'])->whereNumber('id')->middleware('permission:agents.manage');
    Route::get('/agents/{id}/overview', [AgentController::class, 'overview'])->whereNumber('id')->middleware('permission:agents.view');
    Route::get('/customers', [CustomerController::class, 'index'])->middleware('permission:customers.view,customers.create');
    Route::post('/customers', [CustomerController::class, 'store'])->middleware('permission:customers.create');
    Route::get('/customers/link-suggestions', [CustomerController::class, 'linkSuggestions'])->middleware('permission:customers.create');
    Route::get('/customers/{id}', [CustomerController::class, 'show'])->whereNumber('id')->middleware('permission:customers.view,customers.create');
    Route::patch('/customers/{id}', [CustomerController::class, 'update'])->whereNumber('id')->middleware('permission:customers.create');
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
