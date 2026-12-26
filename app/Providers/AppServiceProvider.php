<?php

namespace App\Providers;

use App\Services\DatabaseLoader;
use App\Services\MailConfig;
use Illuminate\Contracts\Translation\Loader;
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
