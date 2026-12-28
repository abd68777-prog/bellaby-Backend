<?php

use App\Http\Controllers\NotImplementedController;
use App\Http\Controllers\Users\UserActivationController;
use App\Http\Controllers\Users\UserController;
use App\Http\Controllers\Users\UserProfileController;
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
    Route::get('/users', [UserController::class, 'index'])->middleware('permission:users.view,reps.view');
    Route::post('/users', [UserController::class, 'store'])->middleware('permission:users.manage');
    Route::get('/users/options', [UserController::class, 'options']);
    Route::get('/users/{user}', [UserController::class, 'show'])->whereNumber('user')->middleware('permission:users.view,reps.view,attendance.view');
    Route::patch('/users/{user}', [UserController::class, 'update'])->whereNumber('user')->middleware('permission:users.manage');
    Route::post('/users/{user}/activate', [UserActivationController::class, 'activate'])->whereNumber('user')->middleware('permission:users.manage');
    Route::put('/users/{user}/contract', [UserProfileController::class, 'updateContract'])->whereNumber('user')->middleware('permission:contracts.manage');
    Route::post('/users/{user}/deactivate', [UserActivationController::class, 'deactivate'])->whereNumber('user')->middleware('permission:users.manage');
    Route::get('/users/{user}/deactivation-preview', [UserActivationController::class, 'preview'])->whereNumber('user')->middleware('permission:users.manage');
    Route::get('/users/{user}/profile', [UserProfileController::class, 'show'])->whereNumber('user')->middleware('permission:users.view,contracts.manage');
});
