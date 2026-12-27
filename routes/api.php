<?php

use App\Enums\Role;
use App\Http\Middleware\ConnectedSiteAuth;
use App\Services\OneSignIn;
use App\Services\SiteConnector;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

Route::post('/connect', function (Request $request, SiteConnector $connector) {
    $data = $request->validate([
        'code' => ['required', 'string', 'max:100'],
        'name' => ['required', 'string', 'max:120'],
        'url' => ['required', 'url', 'max:255'],
        'token' => ['required', 'string', 'size:64'],
    ]);

    try {
        $token = $connector->accept($data['code'], $data['name'], $data['url'], $data['token']);
    } catch (InvalidArgumentException $e) {
        abort(422, $e->getMessage());
    }

    abort_if($token === null, 403);

    return ['name' => config('app.name'), 'token' => $token];
})->middleware('throttle:10,1');

Route::middleware([ConnectedSiteAuth::class, 'throttle:120,1'])->group(function () {
    Route::post('/sign-in', function (Request $request, OneSignIn $signIn) {
        $data = $request->validate(['email' => ['required', 'email', 'max:255'], 'role' => ['required', Rule::enum(Role::class)]]);
        $url = $signIn->issue($request->attributes->get('connected_site'), $data['email'], Role::from($data['role']));
        abort_if($url === null, 403);

        return ['url' => $url];
    });

    Route::get('/site', fn () => ['name' => config('app.name'), 'url' => config('app.url')]);
});
