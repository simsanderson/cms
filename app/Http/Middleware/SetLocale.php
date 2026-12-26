<?php

namespace App\Http\Middleware;

use App\Services\Languages;
use Closure;
use Illuminate\Http\Request;

/** Shows the language the person picked, if the site still offers it. */
class SetLocale
{
    public function handle(Request $request, Closure $next)
    {
        $locale = $request->cookie('locale');

        if (is_string($locale) && $locale !== 'en' && isset(Languages::all()[$locale])) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
