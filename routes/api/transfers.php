<?php

use App\Http\Controllers\NotImplementedController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/sample-requests', NotImplementedController::class)->middleware('permission:transfers.create,sample_requests.create');
    Route::post('/sample-requests', NotImplementedController::class)->middleware(['permission:sample_requests.create', 'idempotent']);
    Route::get('/sample-requests/{id}', NotImplementedController::class)->middleware('permission:transfers.create,sample_requests.create');
    Route::post('/sample-requests/{id}/cancel', NotImplementedController::class)->middleware('permission:sample_requests.create');
    Route::post('/sample-requests/{id}/reject', NotImplementedController::class)->middleware('permission:transfers.create');
    Route::post('/transfers', NotImplementedController::class)->middleware(['permission:transfers.create', 'idempotent']);
    Route::post('/transfers/{id}/cancel', NotImplementedController::class)->middleware('permission:transfers.create');
    Route::post('/transfers/{id}/receive', NotImplementedController::class)->middleware('permission:transfers.receive');
    Route::get('/withdraw-requests', NotImplementedController::class)->middleware('permission:withdraw.create,withdraw.confirm_on_behalf');
    Route::post('/withdraw-requests', NotImplementedController::class)->middleware(['permission:withdraw.create', 'idempotent']);
    Route::post('/withdraw-requests/{id}/cancel', NotImplementedController::class)->middleware('permission:withdraw.create');
    Route::post('/withdraw-requests/{id}/confirm-on-behalf', NotImplementedController::class)->middleware('permission:withdraw.confirm_on_behalf');
});

Route::middleware('auth:clerk,rep')->group(function (): void {
    Route::get('/transfers', NotImplementedController::class)->middleware('permission:transfers.view,transfers.receive');
    Route::get('/transfers/{id}', NotImplementedController::class)->middleware('permission:transfers.view,transfers.receive');
    Route::get('/withdraw-requests/{id}', NotImplementedController::class)->middleware('permission:withdraw.create,withdraw.confirm_on_behalf');
});
