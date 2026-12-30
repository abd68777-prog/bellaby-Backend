<?php

use App\Http\Controllers\Website\SiteMessageController;
use App\Http\Controllers\Website\SitePageController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/site/messages', [SiteMessageController::class, 'index'])->middleware('permission:site_messages.view,complaints.view');
    Route::post('/site/messages/{id}/handle', [SiteMessageController::class, 'handle'])->whereNumber('id')->middleware('permission:site_messages.handle');
    Route::get('/site/pages/{slug}', [SitePageController::class, 'show'])->middleware('permission:site.manage');
    Route::put('/site/pages/{slug}', [SitePageController::class, 'update'])->middleware('permission:site.manage');
});
