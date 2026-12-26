<?php

namespace App\Http\Middleware;

use App\Models\ConnectedSite;
use App\Services\SiteConnector;
use Closure;
use Illuminate\Http\Request;

class ConnectedSiteAuth
{
    public function handle(Request $request, Closure $next)
    {
        $token = $request->bearerToken();
        $site = $token ? ConnectedSite::where('inbound_token_hash', SiteConnector::hash($token))->first() : null;

        abort_if($site === null, 401);

        $site->update(['last_seen_at' => now()]);
        $request->attributes->set('connected_site', $site);

        return $next($request);
    }
}
