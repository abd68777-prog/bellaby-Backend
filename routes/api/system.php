<?php

use App\Http\Controllers\Notifications\NotificationController;
use App\Http\Controllers\NotImplementedController;
use App\Http\Controllers\Uploads\UploadController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/access-logs', NotImplementedController::class)->middleware('permission:access_logs.view');
    Route::get('/audit-logs', NotImplementedController::class)->middleware('permission:audit.view');
    Route::get('/audit-logs/actions', NotImplementedController::class)->middleware('permission:audit.view');
});

Route::middleware('auth:clerk,rep')->group(function (): void {
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll']);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'read']);
    Route::post('/uploads', [UploadController::class, 'store']);
});
