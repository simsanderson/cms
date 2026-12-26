<?php

namespace App\Http\Middleware;

use App\Models\ConnectedSite;
use App\Models\RemoteCall;
use App\Services\SiteConnector;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ConnectedSiteAuth
{
    public function handle(Request $request, Closure $next)
    {
        $token = $request->bearerToken();
        $site = $token ? ConnectedSite::where('inbound_token_hash', SiteConnector::hash($token))->first() : null;

        abort_if($site === null, 401);

        $site->update(['last_seen_at' => now()]);
        $request->attributes->set('connected_site', $site);

        $response = $next($request);

        // The other site says who it is acting for; this site records it as that site's claim.
        $actor = $request->header('X-Cms-Actor');
        RemoteCall::create([
            'connected_site_id' => $site->id,
            'site_name' => $site->name,
            'actor' => $actor ? Str::limit(rawurldecode($actor), 250, '') : null,
            'method' => $request->method(),
            'path' => Str::limit($request->path(), 250, ''),
            'status' => $response->getStatusCode(),
        ]);

        return $response;
    }
}
