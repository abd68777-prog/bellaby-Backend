<?php

use App\Http\Controllers\PublicWebsite\ContactController;
use App\Http\Controllers\PublicWebsite\ProductController;
use App\Http\Controllers\PublicWebsite\SiteController;
use App\Http\Controllers\PublicWebsite\WhereToBuyController;
use Illuminate\Support\Facades\Route;

Route::post('/public/contact', ContactController::class)->middleware('throttle:contact');
Route::get('/public/pages/{slug}', [SiteController::class, 'page']);
Route::get('/public/products', [ProductController::class, 'index']);
Route::get('/public/products/{slug}', [ProductController::class, 'show']);
Route::get('/public/site', [SiteController::class, 'show']);
Route::get('/public/where-to-buy', WhereToBuyController::class);
