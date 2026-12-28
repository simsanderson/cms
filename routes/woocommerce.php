<?php

use App\Http\Controllers\WooController;
use App\Http\Middleware\RecordWooCalls;
use App\Support\Woo;
use Illuminate\Support\Facades\Route;

// As WooCommerce's REST API, for shipping services. No session and no cookies: a key on every call.
Route::middleware(['throttle:240,1', RecordWooCalls::class])->group(function () {
    Route::get('/wp-json', [WooController::class, 'index']);
    Route::prefix('/wp-json/wc/{version}')->where(['version' => implode('|', Woo::VERSIONS)])->group(function () {
        Route::get('/', [WooController::class, 'version']);
        Route::get('/orders', [WooController::class, 'orders']);
        Route::get('/orders/{id}', [WooController::class, 'order'])->whereNumber('id');
        Route::match(['put', 'post', 'patch'], '/orders/{id}', [WooController::class, 'update'])->whereNumber('id');
        Route::get('/orders/{id}/notes', [WooController::class, 'notes'])->whereNumber('id');
        Route::post('/orders/{id}/notes', [WooController::class, 'note'])->whereNumber('id');
    });
    Route::any('/wp-json/{rest}', [WooController::class, 'unknown'])->where('rest', '.*');
});
