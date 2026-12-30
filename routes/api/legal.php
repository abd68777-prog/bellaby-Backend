<?php

use App\Http\Controllers\Legal\DisputeController;
use App\Http\Controllers\NotImplementedController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/disputes', [DisputeController::class, 'index'])->middleware('permission:disputes.view');
    Route::post('/disputes', [DisputeController::class, 'store'])->middleware('permission:disputes.manage,disputes.decide');
    Route::get('/disputes/{dispute}', [DisputeController::class, 'show'])->whereNumber('dispute')->middleware(['permission:disputes.view', 'log-access']);
    Route::post('/disputes/{id}/close-resolved', [DisputeController::class, 'closeResolved'])->whereNumber('id')->middleware('permission:disputes.manage');
    Route::post('/disputes/{id}/complete-stage', [DisputeController::class, 'completeStage'])->whereNumber('id')->middleware('permission:disputes.manage');
    Route::post('/disputes/{id}/decision', [DisputeController::class, 'decide'])->whereNumber('id')->middleware('permission:disputes.decide');
    Route::post('/disputes/{id}/execute', [DisputeController::class, 'execute'])->whereNumber('id')->middleware('permission:disputes.manage');
    Route::post('/disputes/{id}/recommendation', [DisputeController::class, 'recommend'])->whereNumber('id')->middleware('permission:disputes.manage');
    Route::get('/legal-documents', NotImplementedController::class)->middleware('permission:legal.view');
    Route::post('/legal-documents', NotImplementedController::class)->middleware('permission:legal.manage');
    Route::get('/legal-documents/{id}', NotImplementedController::class)->middleware('permission:legal.view');
    Route::patch('/legal-documents/{id}', NotImplementedController::class)->middleware('permission:legal.manage');
    Route::post('/legal-documents/{id}/intentional-expiry', NotImplementedController::class)->middleware('permission:legal.manage');
    Route::post('/legal-documents/{id}/versions', NotImplementedController::class)->middleware('permission:legal.manage');
});
