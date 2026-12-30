<?php

use App\Http\Controllers\NotImplementedController;
use App\Http\Controllers\Plans\PlanController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    $month = '[0-9]{4}-(0[1-9]|1[0-2])';

    Route::get('/periodic-reports', NotImplementedController::class)->middleware('permission:periodic_reports.create,periodic_reports.review,periodic_reports.decide');
    Route::post('/periodic-reports', NotImplementedController::class)->middleware('permission:periodic_reports.create');
    Route::get('/periodic-reports/{id}', NotImplementedController::class)->middleware('permission:periodic_reports.create,periodic_reports.review,periodic_reports.decide');
    Route::patch('/periodic-reports/{id}', NotImplementedController::class)->middleware('permission:periodic_reports.create');
    Route::post('/periodic-reports/{id}/decision', NotImplementedController::class)->middleware('permission:periodic_reports.decide');
    Route::post('/periodic-reports/{id}/review', NotImplementedController::class)->middleware('permission:periodic_reports.review');
    Route::post('/periodic-reports/{id}/submit', NotImplementedController::class)->middleware('permission:periodic_reports.create');
    Route::get('/periodic-reports/{id}/versions', NotImplementedController::class)->middleware('permission:periodic_reports.create,periodic_reports.review,periodic_reports.decide');
    Route::get('/plans/{department}/{month}', [PlanController::class, 'show'])->where('month', $month)->middleware('permission:plans.view,plans.approve,dashboard.sales_manager,dashboard.scientific_manager');
    Route::post('/plans/{department}/{month}/revisions', [PlanController::class, 'revise'])->where('month', $month)->middleware('permission:plans.view');
    Route::post('/plans/{department}/{month}/revisions/{id}/decision', [PlanController::class, 'decide'])->where('month', $month)->middleware('permission:plans.approve');
});
