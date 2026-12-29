<?php

use App\Http\Controllers\Field\AttendanceSessionController;
use App\Http\Controllers\Field\DailyReportController;
use App\Http\Controllers\Field\VisitController;
use App\Http\Controllers\Field\VisitPointController;
use App\Http\Controllers\NotImplementedController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/attendance-sessions', [AttendanceSessionController::class, 'index'])->middleware('permission:attendance.view');
    Route::post('/daily-reports/{id}/rating', [DailyReportController::class, 'rate'])->whereNumber('id')->middleware('permission:daily_reports.rate');
    Route::get('/manager-visits', NotImplementedController::class)->middleware('permission:manager_visits.create');
    Route::post('/manager-visits', NotImplementedController::class)->middleware(['permission:manager_visits.create', 'idempotent']);
    Route::get('/market-intel', NotImplementedController::class)->middleware('permission:market_intel.view');
    Route::post('/visit-points/merge', [VisitPointController::class, 'merge'])->middleware('permission:visit_points.merge');
    Route::post('/visit-points/reject-visits', [VisitPointController::class, 'rejectVisitsOfPoints'])->middleware('permission:visits.decide');
    Route::patch('/visit-points/{id}', [VisitPointController::class, 'update'])->whereNumber('id')->middleware('permission:visit_points.manage');
    Route::post('/visit-points/{id}/reactivate', [VisitPointController::class, 'reactivate'])->whereNumber('id')->middleware('permission:visit_points.manage');
    Route::post('/visit-points/{id}/reject-visits', [VisitPointController::class, 'rejectVisits'])->whereNumber('id')->middleware('permission:visits.decide');
    Route::get('/visits', [VisitController::class, 'index'])->middleware('permission:visits.view,visits.decide,customers.view');
    Route::get('/visits/map', [VisitController::class, 'map'])->middleware('permission:visits.view,visits.decide');
    Route::post('/visits/{id}/decision', [VisitController::class, 'decide'])->whereNumber('id')->middleware('permission:visits.decide');
});

Route::middleware('auth:clerk,rep')->group(function (): void {
    Route::get('/daily-reports', [DailyReportController::class, 'index'])->middleware('permission:daily_reports.view,daily_reports.rate');
    Route::get('/daily-reports/{id}', [DailyReportController::class, 'show'])->whereNumber('id')->middleware('permission:daily_reports.view,daily_reports.rate');
    Route::post('/daily-reports/{id}/notes', [DailyReportController::class, 'addNote'])->whereNumber('id')->middleware('permission:daily_reports.rate');
    Route::get('/market-intel/fields', NotImplementedController::class);
    Route::get('/visit-points', [VisitPointController::class, 'index'])->middleware('permission:visit_points.view,visit_points.manage,visit_points.merge,manager_visits.create');
    Route::get('/visit-points/{id}', [VisitPointController::class, 'show'])->whereNumber('id')->middleware('permission:visit_points.view,visit_points.manage,visit_points.merge,manager_visits.create');
    Route::get('/visits/{id}', [VisitController::class, 'show'])->whereNumber('id')->middleware('permission:visits.view,visits.decide,customers.view');
});
