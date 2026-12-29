<?php

use App\Http\Controllers\Logs\AccessLogController;
use App\Http\Controllers\Logs\AuditLogController;
use App\Http\Controllers\Notifications\NotificationController;
use App\Http\Controllers\Uploads\UploadController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/access-logs', AccessLogController::class)->middleware('permission:access_logs.view');
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->middleware('permission:audit.view');
    Route::get('/audit-logs/actions', [AuditLogController::class, 'actions'])->middleware('permission:audit.view');
});

Route::middleware('auth:clerk,rep')->group(function (): void {
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll']);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'read']);
    Route::post('/uploads', [UploadController::class, 'store']);
});
