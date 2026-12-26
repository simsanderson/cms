<?php

namespace App\Providers;

use App\Models\PushSubscription;
use App\Services\DatabaseLoader;
use App\Services\MailConfig;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->extend('translation.loader', fn (Loader $files) => new DatabaseLoader($files));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Signing out stops notifications to the device that signed out.
        Event::listen(Logout::class, function () {
            if (request()->hasSession() && $device = request()->session()->get('push_device')) {
                PushSubscription::where('endpoint_hash', $device)->delete();
            }
        });

        try {
            MailConfig::apply();
        } catch (Throwable $e) {
            // A site that is not set up yet has no database to read.
            if (file_exists(base_path('site.php'))) {
                report($e);
            }
        }
    }
}
