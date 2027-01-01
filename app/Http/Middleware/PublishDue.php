<?php

namespace App\Http\Middleware;

use App\Models\Page;
use Closure;
use Illuminate\Http\Request;

/** There is no clock running on shared hosting, so a page whose time has come goes out with the next visit. */
class PublishDue
{
    public function handle(Request $request, Closure $next)
    {
        // Looked for before writing, so an ordinary visit only reads.
        rescue(function () {
            $due = Page::where('published', false)->where('publish_at', '<=', now());

            if ((clone $due)->exists()) {
                $due->get()->each(fn (Page $page) => $page->update(['published' => true]));
            }
        });

        return $next($request);
    }
}
