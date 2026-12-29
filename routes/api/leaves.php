<?php

use App\Http\Controllers\Leaves\LeaveController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/leaves', [LeaveController::class, 'index'])->middleware('permission:leaves.create,leaves.approve,leaves.view_all');
    Route::post('/leaves', [LeaveController::class, 'store'])->middleware('permission:leaves.create');
    Route::post('/leaves/{id}/decision', [LeaveController::class, 'decide'])->whereNumber('id')->middleware('permission:leaves.approve');
});

Route::middleware('auth:clerk,rep')->group(function (): void {
    Route::post('/leaves/{id}/cancel', [LeaveController::class, 'cancel'])->whereNumber('id')->middleware('permission:leaves.create');
});
