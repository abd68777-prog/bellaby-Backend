<?php

use App\Http\Controllers\NotImplementedController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/disputes', NotImplementedController::class)->middleware('permission:disputes.view');
    Route::post('/disputes', NotImplementedController::class)->middleware('permission:disputes.manage');
    Route::get('/disputes/{id}', NotImplementedController::class)->middleware(['permission:disputes.view', 'log-access']);
    Route::post('/disputes/{id}/close-resolved', NotImplementedController::class)->middleware('permission:disputes.manage');
    Route::post('/disputes/{id}/complete-stage', NotImplementedController::class)->middleware('permission:disputes.manage');
    Route::post('/disputes/{id}/decision', NotImplementedController::class)->middleware('permission:disputes.decide');
    Route::post('/disputes/{id}/execute', NotImplementedController::class)->middleware('permission:disputes.manage');
    Route::post('/disputes/{id}/recommendation', NotImplementedController::class)->middleware('permission:disputes.manage');
    Route::get('/legal-documents', NotImplementedController::class)->middleware('permission:legal.view');
    Route::post('/legal-documents', NotImplementedController::class)->middleware('permission:legal.manage');
    Route::get('/legal-documents/{id}', NotImplementedController::class)->middleware('permission:legal.view');
    Route::patch('/legal-documents/{id}', NotImplementedController::class)->middleware('permission:legal.manage');
    Route::post('/legal-documents/{id}/intentional-expiry', NotImplementedController::class)->middleware('permission:legal.manage');
    Route::post('/legal-documents/{id}/versions', NotImplementedController::class)->middleware('permission:legal.manage');
});
