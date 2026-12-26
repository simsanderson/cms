<?php

use App\Http\Controllers\PageController;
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

// Last: any other single-word address is a page.
Route::get('/{slug}', [PageController::class, 'show'])
    ->where('slug', '(?!(?:'.implode('|', Page::RESERVED).')$)[a-z0-9-]+');
