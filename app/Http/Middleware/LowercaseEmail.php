<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Email addresses are one address however they are capitalised, on every kind of database. */
class LowercaseEmail
{
    public function handle(Request $request, Closure $next)
    {
        if (is_string($email = $request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($email))]);
        }

        return $next($request);
    }
}
