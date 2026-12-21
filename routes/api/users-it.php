<?php

use App\Http\Controllers\NotImplementedController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/blocks', NotImplementedController::class)->middleware('permission:security.manage');
    Route::post('/blocks', NotImplementedController::class)->middleware('permission:security.manage');
    Route::post('/blocks/{id}/lift', NotImplementedController::class)->middleware('permission:security.manage');
    Route::get('/delegations', NotImplementedController::class)->middleware('permission:delegations.manage');
    Route::post('/delegations', NotImplementedController::class)->middleware('permission:delegations.manage');
    Route::get('/delegations/scope', NotImplementedController::class)->middleware('permission:delegations.manage');
    Route::post('/delegations/{id}/end', NotImplementedController::class)->middleware('permission:delegations.manage');
    Route::get('/device-change-requests', NotImplementedController::class)->middleware('permission:devices.manage');
    Route::post('/device-change-requests/{id}/decision', NotImplementedController::class)->middleware('permission:devices.manage');
    Route::get('/devices', NotImplementedController::class)->middleware('permission:devices.manage');
    Route::post('/devices/{id}/revoke', NotImplementedController::class)->middleware('permission:devices.manage');
    Route::get('/permissions', NotImplementedController::class)->middleware('permission:roles.manage');
    Route::get('/roles', NotImplementedController::class)->middleware('permission:roles.manage,users.manage');
    Route::post('/roles', NotImplementedController::class)->middleware('permission:roles.manage');
    Route::put('/roles/{id}', NotImplementedController::class)->middleware('permission:roles.manage');
    Route::delete('/roles/{id}', NotImplementedController::class)->middleware('permission:roles.manage');
    Route::get('/security-events', NotImplementedController::class)->middleware('permission:security.manage');
    Route::post('/security-events/{id}/handle', NotImplementedController::class)->middleware('permission:security.manage');
    Route::get('/users', NotImplementedController::class)->middleware('permission:users.view,reps.view');
    Route::post('/users', NotImplementedController::class)->middleware('permission:users.manage');
    Route::get('/users/options', NotImplementedController::class);
    Route::get('/users/{id}', NotImplementedController::class)->middleware('permission:users.view,reps.view,attendance.view');
    Route::patch('/users/{id}', NotImplementedController::class)->middleware('permission:users.manage');
    Route::post('/users/{id}/activate', NotImplementedController::class)->middleware('permission:users.manage');
    Route::put('/users/{id}/contract', NotImplementedController::class)->middleware('permission:contracts.manage');
    Route::post('/users/{id}/deactivate', NotImplementedController::class)->middleware('permission:users.manage');
    Route::get('/users/{id}/deactivation-preview', NotImplementedController::class)->middleware('permission:users.manage');
    Route::get('/users/{id}/profile', NotImplementedController::class)->middleware('permission:users.view,contracts.manage');
});
