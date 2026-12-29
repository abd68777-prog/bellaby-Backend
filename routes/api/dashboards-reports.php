<?php

use App\Http\Controllers\NotImplementedController;
use App\Http\Controllers\Reports\AccountingReportController;
use App\Http\Controllers\Reports\ReportController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/accounting/attendance-report', [AccountingReportController::class, 'attendance'])->middleware('permission:accounting.reports');
    Route::get('/accounting/deductions-report', [AccountingReportController::class, 'deductions'])->middleware('permission:accounting.reports');
    Route::get('/dashboard/coverage', NotImplementedController::class)->middleware('permission:dashboard.executive,dashboard.sales_manager,dashboard.scientific_manager');
    Route::get('/dashboard/executive', NotImplementedController::class)->middleware('permission:dashboard.executive');
    Route::get('/dashboard/summary', NotImplementedController::class)->middleware('permission:dashboard.warehouse,dashboard.supervisor,dashboard.sales_manager,dashboard.scientific_manager,dashboard.accounting,dashboard.agent');
    Route::get('/reports', [ReportController::class, 'index']);
    Route::get('/reports/{key}', [ReportController::class, 'show']);
});
