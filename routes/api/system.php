<?php

use App\Http\Controllers\NotImplementedController;
use App\Http\Controllers\Uploads\UploadController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/access-logs', NotImplementedController::class)->middleware('permission:access_logs.view');
    Route::get('/audit-logs', NotImplementedController::class)->middleware('permission:audit.view');
    Route::get('/audit-logs/actions', NotImplementedController::class)->middleware('permission:audit.view');
});

Route::middleware('auth:clerk,rep')->group(function (): void {
    Route::get('/notifications', NotImplementedController::class);
    Route::post('/notifications/read-all', NotImplementedController::class);
    Route::post('/notifications/{id}/read', NotImplementedController::class);
    Route::post('/uploads', [UploadController::class, 'store']);
});
