<?php

use App\Http\Controllers\Mobile\AppConfigController;
use App\Http\Controllers\Mobile\HomeController;
use App\Http\Controllers\Mobile\PushTokenController;
use App\Http\Controllers\Mobile\SyncPullController;
use App\Http\Controllers\NotImplementedController;
use Illuminate\Support\Facades\Route;

Route::get('/mobile/config', AppConfigController::class);

Route::middleware('auth:rep')->group(function (): void {
    Route::get('/mobile/home', HomeController::class);
    Route::put('/mobile/push-token', PushTokenController::class);
    Route::get('/mobile/sync/pull', SyncPullController::class);
    Route::post('/mobile/sync/push', NotImplementedController::class);
});
