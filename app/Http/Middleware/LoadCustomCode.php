<?php

namespace App\Http\Middleware;

use App\Services\Custom;
use Closure;
use Illuminate\Http\Request;

/** The site's own code, on the public side only. */
class LoadCustomCode
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->is('admin', 'admin/*', 'api/*', 'setup', 'setup/*', 'up')) {
            Custom::load();
        }

        return $next($request);
    }
}
