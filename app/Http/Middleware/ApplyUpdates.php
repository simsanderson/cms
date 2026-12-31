<?php

namespace App\Http\Middleware;

use App\Services\Updater;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class ApplyUpdates
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('cms.auto_update') && ! config('cms.needs_setup')) {
            try {
                Updater::applyIfNeeded();
            } catch (Throwable $e) {
                report($e);
                abort(503, __('The update did not finish. The details are in storage/logs. If it keeps happening with MySQL, restore the database from your host’s backup.'));
            }
        }

        return $next($request);
    }
}
