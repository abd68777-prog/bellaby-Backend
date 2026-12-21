<?php

use App\Http\Controllers\NotImplementedController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/leaves', NotImplementedController::class)->middleware('permission:leaves.create,leaves.approve,leaves.view_all');
    Route::post('/leaves', NotImplementedController::class)->middleware('permission:leaves.create');
    Route::post('/leaves/{id}/decision', NotImplementedController::class)->middleware('permission:leaves.approve');
});

Route::middleware('auth:clerk,rep')->group(function (): void {
    Route::post('/leaves/{id}/cancel', NotImplementedController::class)->middleware('permission:leaves.create');
});
