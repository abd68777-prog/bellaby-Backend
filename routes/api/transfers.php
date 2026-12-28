<?php

use App\Http\Controllers\NotImplementedController;
use App\Http\Controllers\Transfers\SampleRequestController;
use App\Http\Controllers\Transfers\TransferController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/sample-requests', [SampleRequestController::class, 'index'])->middleware('permission:transfers.create,sample_requests.create');
    Route::post('/sample-requests', [SampleRequestController::class, 'store'])->middleware(['permission:sample_requests.create', 'idempotent']);
    Route::get('/sample-requests/{id}', [SampleRequestController::class, 'show'])->whereNumber('id')->middleware('permission:transfers.create,sample_requests.create');
    Route::post('/sample-requests/{id}/cancel', [SampleRequestController::class, 'cancel'])->whereNumber('id')->middleware('permission:sample_requests.create');
    Route::post('/sample-requests/{id}/reject', [SampleRequestController::class, 'reject'])->whereNumber('id')->middleware('permission:transfers.create');
    Route::post('/transfers', [TransferController::class, 'store'])->middleware(['permission:transfers.create', 'idempotent']);
    Route::post('/transfers/{id}/cancel', [TransferController::class, 'cancel'])->whereNumber('id')->middleware('permission:transfers.create');
    Route::post('/transfers/{id}/receive', [TransferController::class, 'receive'])->whereNumber('id')->middleware('permission:transfers.receive');
    Route::get('/withdraw-requests', NotImplementedController::class)->middleware('permission:withdraw.create,withdraw.confirm_on_behalf');
    Route::post('/withdraw-requests', NotImplementedController::class)->middleware(['permission:withdraw.create', 'idempotent']);
    Route::post('/withdraw-requests/{id}/cancel', NotImplementedController::class)->middleware('permission:withdraw.create');
    Route::post('/withdraw-requests/{id}/confirm-on-behalf', NotImplementedController::class)->middleware('permission:withdraw.confirm_on_behalf');
});

Route::middleware('auth:clerk,rep')->group(function (): void {
    Route::get('/transfers', [TransferController::class, 'index'])->middleware('permission:transfers.view,transfers.receive');
    Route::get('/transfers/{id}', [TransferController::class, 'show'])->whereNumber('id')->middleware('permission:transfers.view,transfers.receive');
    Route::get('/withdraw-requests/{id}', NotImplementedController::class)->middleware('permission:withdraw.create,withdraw.confirm_on_behalf');
});
