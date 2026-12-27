<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Until the site is set up, every address leads to the setup wizard. */
class RunSetupFirst
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('cms.needs_setup') && ! $request->is('setup', 'up', 'language/*')) {
            return redirect('/setup');
        }

        return $next($request);
    }
}
