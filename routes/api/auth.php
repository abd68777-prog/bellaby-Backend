<?php

use App\Http\Controllers\NotImplementedController;
use Illuminate\Support\Facades\Route;

Route::get('/auth/rep/device-change-request', NotImplementedController::class);
Route::post('/auth/rep/device-change-request', NotImplementedController::class);
Route::post('/auth/rep/otp/request', NotImplementedController::class);
Route::post('/auth/rep/otp/verify', NotImplementedController::class);

Route::middleware('auth:rep')->group(function (): void {
    Route::post('/auth/rep/logout', NotImplementedController::class);
});

Route::middleware('auth:clerk,rep')->group(function (): void {
    Route::get('/me', NotImplementedController::class);
    Route::get('/me/profile', NotImplementedController::class);
});

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/me/assignees', NotImplementedController::class);
    Route::get('/me/pending-decisions', NotImplementedController::class)->middleware('permission:pending_decisions.view');
});
