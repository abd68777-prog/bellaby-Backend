<?php

use App\Http\Controllers\Deductions\DeductionController;
use App\Http\Controllers\NotImplementedController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/deductions', [DeductionController::class, 'index'])->middleware('permission:deductions.view');
    Route::post('/deductions', [DeductionController::class, 'store'])->middleware(['permission:deductions.create', 'idempotent']);
    Route::post('/deductions/{deduction}/reverse', [DeductionController::class, 'reverse'])->whereNumber('deduction')->middleware('permission:deductions.create');
    Route::get('/department-requests', NotImplementedController::class)->middleware('permission:department_requests.view');
    Route::get('/department-requests/{id}', NotImplementedController::class)->middleware('permission:department_requests.view');
    Route::post('/department-requests/{id}/complete', NotImplementedController::class)->middleware('permission:department_requests.view');
    Route::post('/department-requests/{id}/decision', NotImplementedController::class)->middleware('permission:department_requests.view');
    Route::post('/tasks', NotImplementedController::class)->middleware('permission:tasks.view');
    Route::post('/tasks/{id}/reassign', NotImplementedController::class)->middleware('permission:tasks.view');
    Route::post('/tasks/{id}/resolve', NotImplementedController::class)->middleware('permission:tasks.resolve_overdue');
    Route::post('/tasks/{id}/submissions/{submission_id}/decision', NotImplementedController::class)->middleware('permission:tasks.view');
});

Route::middleware('auth:clerk,rep')->group(function (): void {
    Route::get('/tasks', NotImplementedController::class)->middleware('permission:tasks.view');
    Route::get('/tasks/{id}', NotImplementedController::class)->middleware('permission:tasks.view');
    Route::post('/tasks/{id}/start', NotImplementedController::class)->middleware('permission:tasks.view');
    Route::post('/tasks/{id}/submissions', NotImplementedController::class)->middleware('permission:tasks.view');
});
