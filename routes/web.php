<?php

use App\Http\Controllers\AppManifestController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\FormController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\SetupController;
use App\Models\Page;
use App\Services\Languages;
use Illuminate\Support\Facades\Route;

Route::get('/', [PageController::class, 'home']);

Route::get('/setup', [SetupController::class, 'show']);
Route::post('/setup', [SetupController::class, 'store']);

Route::get('/language/{code}', function (string $code) {
    abort_unless(isset(Languages::all()[$code]), 404);

    return back()->withCookie(cookie()->forever('locale', $code));
});

Route::get('/blog', [BlogController::class, 'index']);
Route::get('/blog/{slug}', [BlogController::class, 'show']);

Route::get('/form/{slug}', [FormController::class, 'show']);
Route::post('/form/{slug}', [FormController::class, 'send'])->middleware('throttle:form');
Route::get('/form/{slug}/paid', [FormController::class, 'paid'])->middleware('throttle:20,1');
Route::get('/form/{slug}/cancelled', [FormController::class, 'cancelled']);

// Installing as an app.
Route::get('/app-manifest', [AppManifestController::class, 'site']);
Route::get('/admin-manifest', [AppManifestController::class, 'admin']);
Route::view('/offline', 'offline');

Route::post('/push-subscription', [PushSubscriptionController::class, 'store']);
Route::delete('/push-subscription', [PushSubscriptionController::class, 'destroy']);

require __DIR__.'/admin.php';

// Last: any other single-word address is a page.
Route::get('/{slug}', [PageController::class, 'show'])
    ->where('slug', '(?!(?:'.implode('|', Page::RESERVED).')$)[a-z0-9-]+');
