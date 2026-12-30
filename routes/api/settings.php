<?php

use App\Http\Controllers\Geo\GeoController;
use App\Http\Controllers\Geo\GovernorateController;
use App\Http\Controllers\Geo\RegionController;
use App\Http\Controllers\Holidays\HolidayController;
use App\Http\Controllers\Lists\ListEntryController;
use App\Http\Controllers\Lists\LookupController;
use App\Http\Controllers\Settings\AppVersionController;
use App\Http\Controllers\Settings\ComparisonGroupController;
use App\Http\Controllers\Settings\KpiWeightController;
use App\Http\Controllers\Settings\SettingsController;
use App\Http\Controllers\Settings\SiteSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/comparison-groups', [ComparisonGroupController::class, 'index'])->middleware('permission:kpi.manage,scores.view');
    Route::put('/comparison-groups', [ComparisonGroupController::class, 'update'])->middleware('permission:kpi.manage');
    Route::post('/geo/governorates', [GovernorateController::class, 'store'])->middleware('permission:geo.manage');
    Route::patch('/geo/governorates/{governorate}', [GovernorateController::class, 'update'])->whereNumber('governorate')->middleware('permission:geo.manage');
    Route::post('/geo/regions', [RegionController::class, 'store'])->middleware('permission:geo.manage');
    Route::patch('/geo/regions/{region}', [RegionController::class, 'update'])->whereNumber('region')->middleware('permission:geo.manage');
    Route::post('/holidays', [HolidayController::class, 'store'])->middleware('permission:holidays.manage');
    Route::delete('/holidays/{holiday}', [HolidayController::class, 'destroy'])->whereNumber('holiday')->middleware('permission:holidays.manage');
    Route::get('/kpi-weights', [KpiWeightController::class, 'index'])->middleware('permission:kpi.manage,scores.view');
    Route::put('/kpi-weights', [KpiWeightController::class, 'update'])->middleware('permission:kpi.manage');
    Route::get('/lists/{key}', [ListEntryController::class, 'index']);
    Route::post('/lists/{key}', [ListEntryController::class, 'store'])->middleware('permission:lists.manage');
    Route::patch('/lists/{key}/{entry}', [ListEntryController::class, 'update'])->whereNumber('entry')->middleware('permission:lists.manage');
    Route::patch('/settings', [SettingsController::class, 'update'])->middleware('permission:settings.manage');
    Route::get('/settings/app-version', [AppVersionController::class, 'show'])->middleware('permission:app_versions.manage');
    Route::put('/settings/app-version', [AppVersionController::class, 'update'])->middleware('permission:app_versions.manage');
    Route::get('/settings/site', [SiteSettingsController::class, 'show'])->middleware('permission:site.manage');
    Route::put('/settings/site', [SiteSettingsController::class, 'update'])->middleware('permission:site.manage');
});

Route::middleware('auth:clerk,rep')->group(function (): void {
    Route::get('/geo', GeoController::class);
    Route::get('/holidays', [HolidayController::class, 'index']);
    Route::get('/lookups', LookupController::class);
    Route::get('/settings', [SettingsController::class, 'show']);
});
