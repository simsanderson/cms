<?php

use App\Http\Controllers\AppManifestController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\FormController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\RegisterController;
use App\Services\OneSignIn;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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

// Visitors making their own account, where the site allows it.
Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'show']);
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:register');
    Route::get('/register/confirm/{user}', [RegisterController::class, 'confirm'])->middleware(['signed:relative', 'throttle:20,1'])->name('register.confirm');
    Route::post('/register/confirm/{user}', [RegisterController::class, 'confirmed'])->middleware(['signed:relative', 'throttle:10,1']);
});

// Arriving from a connected site, with a pass it asked for in your name.
Route::get('/admin/enter/{ticket}', function (Request $request, OneSignIn $signIn, string $ticket) {
    $user = $signIn->redeem($ticket);

    if (! $user) {
        return redirect('/admin/login');
    }

    Auth::login($user);
    $request->session()->regenerate();

    return redirect('/admin')->header('Referrer-Policy', 'no-referrer');
})->middleware('throttle:20,1');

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
