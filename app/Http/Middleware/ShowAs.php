<?php

namespace App\Http\Middleware;

use App\Support\ViewAs;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * While staff look at the site as someone else, public pages are drawn for that person. Only for
 * reading: anything sent is still sent by the one signed in, and the admin is untouched.
 */
class ShowAs
{
    public function handle(Request $request, Closure $next): mixed
    {
        ViewAs::$showing = null;
        $as = $request->hasSession() ? $request->session()->get('view_as') : null;

        if (! $as || ! $request->isMethod('get') || $request->is('admin', 'admin/*') || ! $request->user()?->role->editsContent()) {
            return $next($request);
        }

        ViewAs::$showing = $as;

        if ($as === 'visitor') {
            Auth::viaRequest('nobody', fn () => null);
            config(['auth.guards.nobody' => ['driver' => 'nobody']]);
            Auth::shouldUse('nobody');
        } else {
            $standIn = ViewAs::standIn($as);
            Auth::viaRequest('stand-in', fn () => $standIn);
            config(['auth.guards.stand-in' => ['driver' => 'stand-in']]);
            Auth::shouldUse('stand-in');
        }

        try {
            $response = $next($request);
        } finally {
            Auth::shouldUse('web');
        }

        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
