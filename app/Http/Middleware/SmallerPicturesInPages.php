<?php

namespace App\Http\Middleware;

use App\Services\SmallerPictures;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SmallerPicturesInPages
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        // Public pages only: the admin and the builder work with the pictures themselves.
        if ($request->isMethod('get') && ! $request->is('admin', 'admin/*') && $response instanceof Response && $response->getStatusCode() === 200
            && str_starts_with((string) $response->headers->get('content-type'), 'text/html') && is_string($html = $response->getContent())) {
            $response->setContent(rescue(fn () => app(SmallerPictures::class)->into($html), $html));
        }

        return $response;
    }
}
