<?php

use App\Http\Controllers\Auth\DeviceChangeRequestController;
use App\Http\Controllers\Auth\MeController;
use App\Http\Controllers\Auth\PendingDecisionController;
use App\Http\Controllers\Auth\RepLogoutController;
use App\Http\Controllers\Auth\RepOtpController;
use Illuminate\Support\Facades\Route;

Route::get('/auth/rep/device-change-request', [DeviceChangeRequestController::class, 'show']);
Route::post('/auth/rep/device-change-request', [DeviceChangeRequestController::class, 'store']);
Route::post('/auth/rep/otp/request', [RepOtpController::class, 'request']);
Route::post('/auth/rep/otp/verify', [RepOtpController::class, 'verify']);

Route::middleware('auth:rep')->group(function (): void {
    Route::post('/auth/rep/logout', RepLogoutController::class);
});

Route::middleware('auth:clerk,rep')->group(function (): void {
    Route::get('/me', [MeController::class, 'show']);
    Route::get('/me/profile', [MeController::class, 'profile']);
});

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/me/assignees', [MeController::class, 'assignees']);
    Route::get('/me/pending-decisions', [PendingDecisionController::class, 'index'])->middleware('permission:pending_decisions.view');
});
