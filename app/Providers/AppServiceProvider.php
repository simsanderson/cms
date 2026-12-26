<?php

namespace App\Providers;

use App\Models\PushSubscription;
use App\Policies\MediaPolicy;
use Awcodes\Curator\Facades\Curator;
use Awcodes\Curator\Models\Media;
use Illuminate\Support\Facades\Gate;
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
        // The media library signs its resized-image addresses with this.
        config(['curator.glide_token' => hash_hmac('sha256', 'media', (string) config('app.key'))]);

        // What may be uploaded. No SVG or HTML: they can carry scripts onto the site.
        Curator::acceptedFileTypes([
            'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif',
            'application/pdf', 'audio/mpeg', 'video/mp4', 'video/webm',
        ]);

        Gate::policy(Media::class, MediaPolicy::class);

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
