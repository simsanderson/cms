<?php

namespace App\Http\Middleware;

use App\Services\PaymentPlans;
use App\Services\Blogs;
use App\Services\Events;
use App\Services\Payments;
use App\Services\Subscriptions;
use App\Services\TaxFiles;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Every few minutes, a visit also has open payments looked into, after its own answer has gone. */
class SweepPayments
{
    public function handle(Request $request, Closure $next): mixed
    {
        $response = $next($request);

        try {
            if ($request->isMethod('GET') && Cache::add('paypal-sweep', 1, now()->addMinutes(10))) {
                defer(function () {
                    app()->instance('sweeping', true);
                    app(Payments::class)->sweep();
                    app(PaymentPlans::class)->sweep();
                    app(Subscriptions::class)->sweep();
                    app(\App\Services\Recurring::class)->sweep();
                    app(\App\Services\Appointments::class)->remind();
                    // Not a payment, but due the same way: reminders of tomorrow's events.
                    app(Events::class)->remind();
                    app(\App\Services\Tuition::class)->remind();
                    app(Blogs::class)->send();
                    app(\App\Services\CartReminders::class)->send();
                    app(TaxFiles::class)->refresh();
                    app()->forgetInstance('sweeping');
                });
            }
        } catch (Throwable $e) {
            report($e);
        }

        return $response;
    }
}
