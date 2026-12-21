<?php

use App\Http\Controllers\NotImplementedController;
use Illuminate\Support\Facades\Route;

Route::get('/mobile/config', NotImplementedController::class);

Route::middleware('auth:rep')->group(function (): void {
    Route::get('/mobile/home', NotImplementedController::class);
    Route::put('/mobile/push-token', NotImplementedController::class);
    Route::get('/mobile/sync/pull', NotImplementedController::class);
    Route::post('/mobile/sync/push', NotImplementedController::class);
});
