<?php

namespace App\Http\Middleware;

use App\Services\Academy;
use Closure;
use Illuminate\Http\Request;

/** A site that has not turned the academy on has none of its addresses. */
class AcademyOn
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(Academy::on(), 404);

        return $next($request);
    }
}
