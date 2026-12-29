<?php

namespace App\Http\Middleware;

use App\Services\CopyMode;
use Closure;
use Illuminate\Http\Request;

/** Tells search engines to leave a copy being worked on alone. */
class HideCopy
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if (CopyMode::on()) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
