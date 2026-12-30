<?php

use App\Http\Controllers\Legal\DisputeController;
use App\Http\Controllers\Legal\LegalDocumentController;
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
    Route::get('/legal-documents', [LegalDocumentController::class, 'index'])->middleware('permission:legal.view');
    Route::post('/legal-documents', [LegalDocumentController::class, 'store'])->middleware('permission:legal.manage');
    Route::get('/legal-documents/{document}', [LegalDocumentController::class, 'show'])->whereNumber('document')->middleware(['permission:legal.view', 'log-access']);
    Route::patch('/legal-documents/{id}', [LegalDocumentController::class, 'update'])->whereNumber('id')->middleware('permission:legal.manage');
    Route::post('/legal-documents/{id}/intentional-expiry', [LegalDocumentController::class, 'markIntentionalExpiry'])->whereNumber('id')->middleware('permission:legal.manage');
    Route::post('/legal-documents/{id}/versions', [LegalDocumentController::class, 'addVersion'])->whereNumber('id')->middleware('permission:legal.manage');
});
