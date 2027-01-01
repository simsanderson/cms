<?php

namespace App\Http\Middleware;

use App\Services\Captcha;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Every form a visitor can send without signing in is checked here, in one place. */
class CheckCaptcha
{
    private const FORMS = ['form/*', 'register', 'newsletter', 'blogs/*/follow', 'events/*/signup', 'checkout', 'book/*', 'blog/*/comment', 'login/link', 'admin/login', 'admin/forgot-password'];

    public function handle(Request $request, Closure $next): mixed
    {
        // Someone signed in has already been through it.
        if (config('captcha.on') && $request->isMethod('post') && $request->is(...self::FORMS) && ! $request->is('book/cancel/*') && ! $request->user()
            && ! Captcha::solved((string) $request->input('captcha'), (string) $request->input('captcha_n'))) {
            // Under "email" so that every one of these forms shows it.
            throw ValidationException::withMessages(['email' => __('We could not check that you are a person. Please send it again.')]);
        }

        return $next($request);
    }
}
