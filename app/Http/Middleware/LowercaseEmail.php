<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Email addresses are one address however they are capitalised, on every kind of database. */
class LowercaseEmail
{
    public function handle(Request $request, Closure $next)
    {
        if (is_string($email = $request->input('email'))) {
            $email = Str::lower(trim($email));

            // A member who knows only their number can still ask for a new password. One that
            // is nobody's is answered just the same.
            if ($request->isMethod('post') && $request->is('admin/forgot-password') && $email !== '' && ! str_contains($email, '@')) {
                $email = User::whereRaw('lower(number) = ?', [$email])->value('email') ?? 'nobody@nowhere.invalid';
            }

            $request->merge(['email' => $email]);
        }

        return $next($request);
    }
}
