<?php

use App\Http\Controllers\Monitoring\FlagController;
use App\Http\Controllers\Monitoring\InvestigationController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/investigations', [InvestigationController::class, 'index'])->middleware('permission:investigations.view');
    Route::post('/investigations', [InvestigationController::class, 'store'])->middleware('permission:investigations.manage');
    Route::get('/investigations/{investigation}', [InvestigationController::class, 'show'])->whereNumber('investigation')->middleware(['permission:investigations.view', 'log-access']);
    Route::post('/investigations/{id}/close-no-violation', [InvestigationController::class, 'closeNoViolation'])->whereNumber('id')->middleware('permission:investigations.manage');
    Route::post('/investigations/{id}/complete-stage', [InvestigationController::class, 'completeStage'])->whereNumber('id')->middleware('permission:investigations.manage');
    Route::post('/investigations/{id}/decision', [InvestigationController::class, 'decide'])->whereNumber('id')->middleware('permission:investigations.decide');
    Route::post('/investigations/{id}/submit-for-decision', [InvestigationController::class, 'submitForDecision'])->whereNumber('id')->middleware('permission:investigations.manage');
    Route::get('/qa-flags', [FlagController::class, 'index'])->middleware('permission:flags.view');
    Route::get('/qa-flags/subjects', [FlagController::class, 'subjects'])->middleware('permission:flags.view');
    Route::get('/qa-flags/{id}', [FlagController::class, 'show'])->whereNumber('id')->middleware('permission:flags.view');
    Route::post('/qa-flags/{id}/decision', [FlagController::class, 'decide'])->whereNumber('id')->middleware('permission:flags.decide');
});
