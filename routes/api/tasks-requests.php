<?php

use App\Http\Controllers\Deductions\DeductionController;
use App\Http\Controllers\NotImplementedController;
use App\Http\Controllers\Tasks\TaskController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/deductions', [DeductionController::class, 'index'])->middleware('permission:deductions.view');
    Route::post('/deductions', [DeductionController::class, 'store'])->middleware(['permission:deductions.create', 'idempotent']);
    Route::post('/deductions/{deduction}/reverse', [DeductionController::class, 'reverse'])->whereNumber('deduction')->middleware('permission:deductions.create');
    Route::get('/department-requests', NotImplementedController::class)->middleware('permission:department_requests.view');
    Route::get('/department-requests/{id}', NotImplementedController::class)->middleware('permission:department_requests.view');
    Route::post('/department-requests/{id}/complete', NotImplementedController::class)->middleware('permission:department_requests.view');
    Route::post('/department-requests/{id}/decision', NotImplementedController::class)->middleware('permission:department_requests.view');
    Route::post('/tasks', [TaskController::class, 'store'])->middleware('permission:tasks.view');
    Route::post('/tasks/{id}/reassign', [TaskController::class, 'reassign'])->whereNumber('id')->middleware('permission:tasks.view');
    Route::post('/tasks/{id}/resolve', [TaskController::class, 'resolve'])->whereNumber('id')->middleware(['permission:tasks.resolve_overdue', 'idempotent']);
    Route::post('/tasks/{id}/submissions/{submissionId}/decision', [TaskController::class, 'decide'])->whereNumber(['id', 'submissionId'])->middleware('permission:tasks.view');
});

Route::middleware('auth:clerk,rep')->group(function (): void {
    Route::get('/tasks', [TaskController::class, 'index'])->middleware('permission:tasks.view');
    Route::get('/tasks/{id}', [TaskController::class, 'show'])->whereNumber('id')->middleware('permission:tasks.view');
    Route::post('/tasks/{id}/start', [TaskController::class, 'start'])->whereNumber('id')->middleware('permission:tasks.view');
    Route::post('/tasks/{id}/submissions', [TaskController::class, 'submit'])->whereNumber('id')->middleware('permission:tasks.view');
});
