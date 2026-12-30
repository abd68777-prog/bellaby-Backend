<?php

use App\Http\Controllers\Dashboards\DashboardController;
use App\Http\Controllers\Reports\AccountingReportController;
use App\Http\Controllers\Reports\ReportController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/accounting/attendance-report', [AccountingReportController::class, 'attendance'])->middleware('permission:accounting.reports');
    Route::get('/accounting/deductions-report', [AccountingReportController::class, 'deductions'])->middleware('permission:accounting.reports');
    Route::get('/dashboard/coverage', [DashboardController::class, 'coverage'])->middleware('permission:dashboard.executive,dashboard.sales_manager,dashboard.scientific_manager');
    Route::get('/dashboard/executive', [DashboardController::class, 'executive'])->middleware('permission:dashboard.executive');
    Route::get('/dashboard/summary', [DashboardController::class, 'summary'])->middleware('permission:dashboard.warehouse,dashboard.supervisor,dashboard.sales_manager,dashboard.scientific_manager,dashboard.accounting,dashboard.agent');
    Route::get('/reports', [ReportController::class, 'index']);
    Route::get('/reports/{key}', [ReportController::class, 'show']);
});
