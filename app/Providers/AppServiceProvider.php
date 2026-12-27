<?php

namespace App\Providers;

use App\Support\FieldNames;
use Illuminate\Support\Facades\Validator;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use App\Enums\Role;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\DatabaseLoader;
use App\Services\MailConfig;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->extend('translation.loader', fn (Loader $files) => new DatabaseLoader($files));
    }

    public function boot(): void
    {
        Validator::resolver(fn (...$arguments) => new FieldNames(...$arguments));
        // Public forms: a few a minute from one address, and a ceiling on each form whatever
        // addresses are claimed.
        RateLimiter::for('register', fn (Request $request) => [
            Limit::perMinute(5)->by($request->ip()),
            Limit::perMinute(30)->by('register'),
        ]);
        RateLimiter::for('form', fn (Request $request) => [
            Limit::perMinute(5)->by($request->ip()),
            Limit::perMinute(30)->by('form:'.$request->route('slug')),
        ]);

        Password::defaults(fn () => Password::min(12));

        // Who may do what in the admin. Menu entries, routes and screens all ask here.
        Gate::define('staff', fn (User $user) => $user->role->isStaff());
        Gate::define('content', fn (User $user) => $user->role->editsContent());
        Gate::define('users', fn (User $user) => $user->role->managesUsers());
        Gate::define('owner', fn (User $user) => $user->role === Role::Owner);
        // Anything that reaches another site needs two-step sign-in.
        Gate::define('sites', fn (User $user) => $user->role->managesUsers() && $user->hasTwoStepSignIn());
        Gate::define('owner-sites', fn (User $user) => $user->role === Role::Owner && $user->hasTwoStepSignIn());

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
