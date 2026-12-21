<?php

use App\Http\Controllers\NotImplementedController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:clerk')->group(function (): void {
    Route::get('/site/messages', NotImplementedController::class)->middleware('permission:site_messages.view,complaints.view');
    Route::post('/site/messages/{id}/handle', NotImplementedController::class)->middleware('permission:site_messages.handle');
    Route::get('/site/pages/{slug}', NotImplementedController::class)->middleware('permission:site.manage');
    Route::put('/site/pages/{slug}', NotImplementedController::class)->middleware('permission:site.manage');
});
