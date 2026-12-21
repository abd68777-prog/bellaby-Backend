<?php

use App\Http\Controllers\NotImplementedController;
use Illuminate\Support\Facades\Route;

Route::post('/public/contact', NotImplementedController::class);
Route::get('/public/pages/{slug}', NotImplementedController::class);
Route::get('/public/products', NotImplementedController::class);
Route::get('/public/products/{slug}', NotImplementedController::class);
Route::get('/public/site', NotImplementedController::class);
Route::get('/public/where-to-buy', NotImplementedController::class);
