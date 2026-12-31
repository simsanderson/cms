<?php

namespace App\Providers;

use App\Services\CopyMode;
use Illuminate\Mail\Events\MessageSending;
use App\Services\Languages;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Route;
use Illuminate\Auth\Events\Login;
use App\Services\OneSignIn;
use Illuminate\Support\Facades\URL;
use Illuminate\Auth\Notifications\ResetPassword;
use App\Support\SiteUrl;
use App\Support\FieldNames;
use Illuminate\Support\Facades\Validator;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use App\Enums\Role;
use App\Models\PushSubscription;
use App\Models\Setting;
use App\Models\User;
use App\Services\AiLog;
use App\Services\DatabaseLoader;
use App\Services\MailConfig;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Support\Facades\Cookie;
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
        // Signing in brings the account's language to this device, over whoever used it last.
        Event::listen(Login::class, function (Login $event) {
            if ($event->user->locale) {
                Cookie::queue(cookie()->forever('locale', $event->user->locale));
            }
        });

        // A copy being worked on writes to nobody but its staff.
        Event::listen(MessageSending::class, fn (MessageSending $event) => CopyMode::mail($event->message));

        // While an AI is at work, what it saves and removes is noted so it can be taken back.
        foreach (['created', 'updated', 'deleted'] as $moment) {
            Event::listen("eloquent.$moment: *", fn (string $name, array $data) => AiLog::note($moment, $data[0]));
        }

        // A secure site makes secure links, whatever stands in front of it.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        ResetPassword::createUrlUsing(fn ($user, string $token) => SiteUrl::own(route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()])));
        Validator::resolver(fn (...$arguments) => new FieldNames(...$arguments));
        // Public forms: a few a minute from one address, and a ceiling on each form whatever
        // addresses are claimed.
        RateLimiter::for('register', fn (Request $request) => [
            Limit::perMinute(5)->by($request->ip()),
            Limit::perDay(200)->by('register-day:'.$request->ip()),
            Limit::perMinute(120)->by('register'),
        ]);
        RateLimiter::for('checkout', fn (Request $request) => [
            Limit::perMinute(10)->by($request->ip()),
            Limit::perDay(300)->by('checkout-day:'.$request->ip()),
            Limit::perMinute(120)->by('checkout'),
        ]);
        RateLimiter::for('form', fn (Request $request) => [
            Limit::perMinute(5)->by($request->ip()),
            Limit::perDay(300)->by('form-day:'.$request->ip()),
            Limit::perMinute(120)->by('form:'.$request->route('slug')),
        ]);

        Password::defaults(fn () => Password::min(12));

        // Who may do what in the admin. Menu entries, routes and screens all ask here.
        Gate::define('staff', fn (User $user) => $user->role->isStaff());
        Gate::define('content', fn (User $user) => $user->role->editsContent());
        // What each job reaches. Editors and above reach all of the content ones; admins and owners all of the rest.
        $job = fn (Role ...$roles) => fn (User $user) => $user->role->editsContent() || $user->holds(...$roles);
        $business = fn (Role ...$roles) => fn (User $user) => $user->role->managesUsers() || $user->holds(...$roles);
        Gate::define('mark', $job(Role::Instructor, Role::Principal));
        Gate::define('classes', $job(Role::Instructor, Role::Principal, Role::Secretary));
        Gate::define('learning', $job(Role::Principal, Role::Secretary));
        Gate::define('courses', $job(Role::Principal));
        Gate::define('forms', $job(Role::Principal, Role::Secretary));
        Gate::define('money', $job(Role::Bursar));
        Gate::define('dorms', $job(Role::Principal, Role::DormSupervisor));
        Gate::define('store', $business(Role::StoreManager));
        Gate::define('orders', $business(Role::StoreManager, Role::Bursar));
        // The media library, for those whose work needs a picture or a file.
        Gate::define('files', fn (User $user) => $user->role->editsContent() || $user->holds(Role::Principal, Role::StoreManager) || $user->teaching() !== []);
        Gate::define('write', fn (User $user) => $user->role->editsContent() || ($user->role->isStaff() && \App\Models\Blog::where('user_id', $user->id)->exists()));
        Gate::define('users', fn (User $user) => $user->role->managesUsers());
        Gate::define('owner', fn (User $user) => $user->role === Role::Owner);
        // Anything that reaches another site needs two-step sign-in.
        Gate::define('sites', fn (User $user) => $user->role->managesUsers() && $user->hasTwoStepSignIn());
        Gate::define('owner-sites', fn (User $user) => $user->role === Role::Owner && $user->hasTwoStepSignIn());

        // A sign-in that followed a pass from a connected site proves the two accounts are one person's.
        Event::listen(Login::class, function (Login $event) {
            $waiting = request()->hasSession() ? request()->session()->get('link_sign_in') : null;

            if ($waiting && $waiting[2] === $event->user->getAuthIdentifier()) {
                app(OneSignIn::class)->link(...$waiting);
                request()->session()->forget('link_sign_in');
            }
        });

        // Signing out stops notifications to the device that signed out.
        Event::listen(Logout::class, function () {
            if (request()->hasSession() && $device = request()->session()->get('push_device')) {
                PushSubscription::where('endpoint_hash', $device)->delete();
            }
        });

        // Fortify brings these two without a limit of their own.
        $this->app->booted(function () {
            $limits = ['password.email' => 'throttle:10,1', 'password.update' => 'throttle:10,1',
                'user-password.update' => 'throttle:10,1', 'user-profile-information.update' => 'throttle:10,1'];

            foreach (Route::getRoutes() as $route) {
                if ($limit = $limits[$route->getName()] ?? null) {
                    $route->middleware($limit);
                }
            }
        });

        // A reset password clears the count of wrong ones.
        Event::listen(PasswordReset::class, fn (PasswordReset $event) => RateLimiter::clear('signin-account:'.$event->user->getAuthIdentifier()));

        // The command line has no visitor to ask, so it uses the site's language.
        if ($this->app->runningInConsole() && ! $this->app->runningUnitTests() && file_exists(base_path('site.php'))) {
            app()->setLocale(Languages::site());
        }

        try {
            // The name chosen under Settings, over the one the site was set up with.
            if ($name = Setting::group('site')['name'] ?? null) {
                config(['app.name' => $name]);
            }

            MailConfig::apply();
        } catch (Throwable $e) {
            // A site that is not set up yet has no database to read.
            if (file_exists(base_path('site.php'))) {
                report($e);
            }
        }
    }
}
