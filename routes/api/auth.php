<?php

use App\Http\Controllers\Auth\DeviceChangeRequestController;
use App\Http\Controllers\Auth\RepLogoutController;
use App\Http\Controllers\Auth\RepOtpController;
use App\Http\Controllers\NotImplementedController;
use Illuminate\Support\Facades\Route;

Route::get('/auth/rep/device-change-request', [DeviceChangeRequestController::class, 'show']);
Route::post('/auth/rep/device-change-request', [DeviceChangeRequestController::class, 'store']);
Route::post('/auth/rep/otp/request', [RepOtpController::class, 'request']);
Route::post('/auth/rep/otp/verify', [RepOtpController::class, 'verify']);

Route::middleware('auth:rep')->group(function (): void {
    Route::post('/auth/rep/logout', RepLogoutController::class);
});

Route::middleware('auth:clerk,rep')->group(function (): void {
    Route::get('/me', NotImplementedController::class);
    Route::get('/me/profile', NotImplementedController::class);
});

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/me/assignees', NotImplementedController::class);
    Route::get('/me/pending-decisions', NotImplementedController::class)->middleware('permission:pending_decisions.view');
});
