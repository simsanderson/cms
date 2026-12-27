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
        // What was picked on this device, or else with the account, or else the site's.
        $locale = $request->cookie('locale') ?? $request->user()?->locale;

        app()->setLocale(is_string($locale) && isset(Languages::all()[$locale]) ? $locale : Languages::site());

        return $next($request);
    }
}
