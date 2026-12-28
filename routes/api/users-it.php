<?php

use App\Http\Controllers\Delegations\DelegationController;
use App\Http\Controllers\Devices\DeviceChangeRequestController;
use App\Http\Controllers\Devices\DeviceController;
use App\Http\Controllers\Roles\PermissionController;
use App\Http\Controllers\Roles\RoleController;
use App\Http\Controllers\Security\BlockController;
use App\Http\Controllers\Security\SecurityEventController;
use App\Http\Controllers\Users\UserActivationController;
use App\Http\Controllers\Users\UserController;
use App\Http\Controllers\Users\UserProfileController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/blocks', [BlockController::class, 'index'])->middleware('permission:security.manage');
    Route::post('/blocks', [BlockController::class, 'store'])->middleware('permission:security.manage');
    Route::post('/blocks/{block}/lift', [BlockController::class, 'lift'])->whereNumber('block')->middleware('permission:security.manage');
    Route::get('/delegations', [DelegationController::class, 'index'])->middleware('permission:delegations.manage');
    Route::post('/delegations', [DelegationController::class, 'store'])->middleware('permission:delegations.manage');
    Route::get('/delegations/scope', [DelegationController::class, 'scope'])->middleware('permission:delegations.manage');
    Route::post('/delegations/{delegation}/end', [DelegationController::class, 'end'])->whereNumber('delegation')->middleware('permission:delegations.manage');
    Route::get('/device-change-requests', [DeviceChangeRequestController::class, 'index'])->middleware('permission:devices.manage');
    Route::post('/device-change-requests/{deviceChangeRequest}/decision', [DeviceChangeRequestController::class, 'decide'])->whereNumber('deviceChangeRequest')->middleware('permission:devices.manage');
    Route::get('/devices', [DeviceController::class, 'index'])->middleware('permission:devices.manage');
    Route::post('/devices/{device}/revoke', [DeviceController::class, 'revoke'])->whereNumber('device')->middleware('permission:devices.manage');
    Route::get('/permissions', PermissionController::class)->middleware('permission:roles.manage');
    Route::get('/roles', [RoleController::class, 'index'])->middleware('permission:roles.manage,users.manage');
    Route::post('/roles', [RoleController::class, 'store'])->middleware('permission:roles.manage');
    Route::put('/roles/{role}', [RoleController::class, 'update'])->whereNumber('role')->middleware('permission:roles.manage');
    Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->whereNumber('role')->middleware('permission:roles.manage');
    Route::get('/security-events', [SecurityEventController::class, 'index'])->middleware('permission:security.manage');
    Route::post('/security-events/{securityEvent}/handle', [SecurityEventController::class, 'handle'])->whereNumber('securityEvent')->middleware('permission:security.manage');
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
