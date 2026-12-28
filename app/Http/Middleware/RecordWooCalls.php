<?php

namespace App\Http\Middleware;

use App\Support\Woo;
use Closure;
use Illuminate\Http\Request;

/** Notes what a shipping service asked for, never the keys some send in the address. */
class RecordWooCalls
{
    public function handle(Request $request, Closure $next): mixed
    {
        $response = $next($request);
        $query = collect($request->query())->except(['consumer_key', 'consumer_secret', 'oauth_consumer_key', 'oauth_signature'])->all();
        Woo::record($request->method(), $request->path().($query ? '?'.urldecode(http_build_query($query)) : ''), $response->getStatusCode());

        return $response;
    }
}
