<?php

namespace App\Http\Responses;

use Inertia\Inertia;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\LogoutResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;

/**
 * After signing in or out the page is loaded afresh, so what depends on who is signed in
 * (notifications, install pop-ups) starts again.
 */
class FullLoad implements LoginResponse, LogoutResponse, TwoFactorLoginResponse
{
    public function toResponse($request)
    {
        return Inertia::location($request->user() ? redirect()->intended('/admin')->getTargetUrl() : url('/admin/login'));
    }
}
