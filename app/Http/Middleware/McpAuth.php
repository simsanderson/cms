<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use Closure;
use Illuminate\Http\Request;

/** Lets an outside AI app in with a person's key, as that person. */
class McpAuth
{
    public function handle(Request $request, Closure $next)
    {
        // A web page elsewhere must not be able to reach this through someone's browser.
        $origin = $request->headers->get('Origin');
        abort_if($origin !== null && parse_url($origin, PHP_URL_HOST) !== $request->getHost(), 403);

        $token = $request->bearerToken();
        $key = $token ? ApiKey::with('user')->where('key_hash', ApiKey::hash($token))->first() : null;

        if (! $key || ! $key->user || ! $key->user->role->isStaff()) {
            return response()->json(['error' => 'unauthorized'], 401, ['WWW-Authenticate' => 'Bearer']);
        }

        $key->update(['last_used_at' => now()]);
        auth()->setUser($key->user);
        app()->setLocale($key->user->preferredLocale());
        $request->attributes->set('api_key', $key);

        return $next($request);
    }
}
