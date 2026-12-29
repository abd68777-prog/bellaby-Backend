<?php

use App\Http\Controllers\Agents\CustomerReturnController;
use App\Http\Controllers\NotImplementedController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/agent-returns', NotImplementedController::class)->middleware('permission:agent_returns.create,agent_returns.create_on_behalf,agent_returns.receive,returns.decide');
    Route::post('/agent-returns', NotImplementedController::class)->middleware(['permission:agent_returns.create,agent_returns.create_on_behalf', 'idempotent']);
    Route::get('/agent-returns/{id}', NotImplementedController::class)->middleware('permission:agent_returns.create,agent_returns.create_on_behalf,agent_returns.receive,returns.decide');
    Route::post('/agent-returns/{id}/decision', NotImplementedController::class)->middleware('permission:returns.decide');
    Route::post('/agent-returns/{id}/receive', NotImplementedController::class)->middleware('permission:agent_returns.receive');
    Route::get('/customer-returns', [CustomerReturnController::class, 'index'])->middleware('permission:returns.create,returns.decide');
    Route::post('/customer-returns', [CustomerReturnController::class, 'store'])->middleware(['permission:returns.create', 'idempotent']);
    Route::get('/customer-returns/{id}', [CustomerReturnController::class, 'show'])->whereNumber('id')->middleware('permission:returns.create,returns.decide');
    Route::post('/customer-returns/{id}/decision', [CustomerReturnController::class, 'decide'])->whereNumber('id')->middleware('permission:returns.decide');
});
