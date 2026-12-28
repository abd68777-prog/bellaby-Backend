<?php

use App\Http\Controllers\NotImplementedController;
use App\Http\Controllers\Settings\AppVersionController;
use App\Http\Controllers\Settings\SettingsController;
use App\Http\Controllers\Settings\SiteSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/comparison-groups', NotImplementedController::class)->middleware('permission:kpi.manage,scores.view');
    Route::put('/comparison-groups', NotImplementedController::class)->middleware('permission:kpi.manage');
    Route::post('/geo/governorates', NotImplementedController::class)->middleware('permission:geo.manage');
    Route::patch('/geo/governorates/{id}', NotImplementedController::class)->middleware('permission:geo.manage');
    Route::post('/geo/regions', NotImplementedController::class)->middleware('permission:geo.manage');
    Route::patch('/geo/regions/{id}', NotImplementedController::class)->middleware('permission:geo.manage');
    Route::post('/holidays', NotImplementedController::class)->middleware('permission:holidays.manage');
    Route::delete('/holidays/{id}', NotImplementedController::class)->middleware('permission:holidays.manage');
    Route::get('/kpi-weights', NotImplementedController::class)->middleware('permission:kpi.manage,scores.view');
    Route::put('/kpi-weights', NotImplementedController::class)->middleware('permission:kpi.manage');
    Route::get('/lists/{key}', NotImplementedController::class);
    Route::post('/lists/{key}', NotImplementedController::class)->middleware('permission:lists.manage');
    Route::patch('/lists/{key}/{id}', NotImplementedController::class)->middleware('permission:lists.manage');
    Route::patch('/settings', [SettingsController::class, 'update'])->middleware('permission:settings.manage');
    Route::get('/settings/app-version', [AppVersionController::class, 'show'])->middleware('permission:app_versions.manage');
    Route::put('/settings/app-version', [AppVersionController::class, 'update'])->middleware('permission:app_versions.manage');
    Route::get('/settings/site', [SiteSettingsController::class, 'show'])->middleware('permission:site.manage');
    Route::put('/settings/site', [SiteSettingsController::class, 'update'])->middleware('permission:site.manage');
});

Route::middleware('auth:clerk,rep')->group(function (): void {
    Route::get('/geo', NotImplementedController::class);
    Route::get('/holidays', NotImplementedController::class);
    Route::get('/lookups', NotImplementedController::class);
    Route::get('/settings', [SettingsController::class, 'show']);
});
