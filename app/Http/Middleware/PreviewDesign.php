<?php

namespace App\Http\Middleware;

use App\Models\DesignVersion;
use App\Services\Design;
use Closure;
use Illuminate\Http\Request;

/** Shows the public pages with an unpublished or earlier design, to the person who asked to see it. */
class PreviewDesign
{
    public function handle(Request $request, Closure $next)
    {
        $wanted = $request->hasSession() ? $request->session()->get('design_preview') : null;

        if ($wanted === null || $request->is('admin', 'admin/*') || ! $request->user()?->can('users')) {
            return $next($request);
        }

        $version = is_int($wanted) ? DesignVersion::find($wanted) : null;
        app()->instance('design.preview', $version ? [$version->piece => $version->data] : Design::drafts());

        try {
            $response = $next($request);
            $response->headers->set('Cache-Control', 'no-store, private');

            return $response;
        } finally {
            app()->forgetInstance('design.preview');
        }
    }
}
