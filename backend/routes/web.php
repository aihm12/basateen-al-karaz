<?php

use App\Http\Controllers\WebsiteController;
use App\Http\Middleware\WebsiteResponse;
use Illuminate\Support\Facades\Route;

Route::get('/', [WebsiteController::class, 'shop'])->name('storefront');
Route::view('/about', 'storefront')->name('store.info');
require __DIR__.'/admin.php';

Route::get('/shop', [WebsiteController::class, 'shop'])->name('shop');
Route::middleware(WebsiteResponse::class)->prefix('store-api')->group(function () {
    Route::get('session', [WebsiteController::class, 'session']);
    require __DIR__.'/api.php';
});

Route::get('/payment/return', [WebsiteController::class, 'paymentReturn'])->name('payment.return');
