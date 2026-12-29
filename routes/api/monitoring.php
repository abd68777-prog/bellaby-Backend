<?php

use App\Http\Controllers\Monitoring\FlagController;
use App\Http\Controllers\NotImplementedController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/investigations', NotImplementedController::class)->middleware('permission:investigations.view');
    Route::post('/investigations', NotImplementedController::class)->middleware('permission:investigations.manage');
    Route::get('/investigations/{id}', NotImplementedController::class)->middleware(['permission:investigations.view', 'log-access']);
    Route::post('/investigations/{id}/close-no-violation', NotImplementedController::class)->middleware('permission:investigations.manage');
    Route::post('/investigations/{id}/complete-stage', NotImplementedController::class)->middleware('permission:investigations.manage');
    Route::post('/investigations/{id}/decision', NotImplementedController::class)->middleware('permission:investigations.decide');
    Route::post('/investigations/{id}/submit-for-decision', NotImplementedController::class)->middleware('permission:investigations.manage');
    Route::get('/qa-flags', [FlagController::class, 'index'])->middleware('permission:flags.view');
    Route::get('/qa-flags/subjects', [FlagController::class, 'subjects'])->middleware('permission:flags.view');
    Route::get('/qa-flags/{id}', [FlagController::class, 'show'])->whereNumber('id')->middleware('permission:flags.view');
    Route::post('/qa-flags/{id}/decision', [FlagController::class, 'decide'])->whereNumber('id')->middleware('permission:flags.decide');
});
