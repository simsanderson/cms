<?php

namespace App\Http\Responses;

use Illuminate\Support\Facades\Gate;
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
        $user = $request->user();

        // Signed out: from the site's own menu back to the site, from the admin to sign-in.
        if (! $user) {
            return Inertia::location($request->header('X-Inertia') ? url('/admin/login') : url('/'));
        }

        // Whoever was sent here from a page goes back to it. Members have no admin, so never there.
        $staff = Gate::forUser($user)->allows('staff');
        // Signed in on the site's own page, a member lands on their account.
        $from = (string) parse_url((string) $request->headers->get('referer'), PHP_URL_PATH);
        $site = str_ends_with($from, '/login') && ! str_ends_with($from, '/admin/login');
        $to = redirect()->intended($staff ? '/admin' : ($site ? '/account' : '/'))->getTargetUrl();
        $path = (string) parse_url($to, PHP_URL_PATH);

        return Inertia::location($staff || ! preg_match('#(^|/)admin(/|$)#', $path) ? $to : url('/'));
    }
}
