<?php

use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ApplyUpdates;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HideCopy;
use App\Http\Middleware\LoadCustomCode;
use App\Http\Middleware\LowercaseEmail;
use App\Http\Middleware\PreviewDesign;
use App\Http\Middleware\RunSetupFirst;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\SweepPayments;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Per-site settings (secret key, address) live in site.php, written by `php artisan cms:setup`.
// There is no .env file. Anything already set in the server's environment wins.
// Never for tests: they make their own database, and must not be handed the site's to empty.
$testing = (PHP_SAPI === 'cli' && ($_SERVER['argv'][1] ?? '') === 'test') || getenv('APP_ENV') === 'testing';

if (! $testing && is_file($file = dirname(__DIR__).'/site.php')) {
    foreach (require $file as $key => $value) {
        // Set in either place or neither: env() reads one before the other, so filling only the
        // empty one would let this file override the environment (the tests' own database).
        $value = $_SERVER[$key] ?? $_ENV[$key] ?? (getenv($key) === false ? $value : getenv($key));
        $_ENV[$key] = $_SERVER[$key] = $value;
    }
}

// A new site has no key yet. Give the setup wizard a temporary one, kept in storage, and
// keep sessions in files because there is no database to put them in.
// Web requests only: the command line must not pass these on to the processes it starts.
if (PHP_SAPI !== 'cli' && ! is_file(dirname(__DIR__).'/site.php') && empty($_ENV['APP_KEY']) && empty($_SERVER['APP_KEY']) && getenv('APP_KEY') === false) {
    $keyFile = dirname(__DIR__).'/storage/framework/setup.key';

    if (! is_file($keyFile)) {
        @file_put_contents($keyFile, 'base64:'.base64_encode(random_bytes(32)), LOCK_EX);
    }

    $temporary = [
        'CMS_NEEDS_SETUP' => 'true',
        'APP_KEY' => @file_get_contents($keyFile) ?: 'base64:'.base64_encode(random_bytes(32)),
        'SESSION_DRIVER' => 'file',
        'CACHE_STORE' => 'file',
    ];

    foreach ($temporary as $key => $value) {
        $_ENV[$key] = $_SERVER[$key] = $value;
    }
}

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind the reverse proxy on the server, which terminates TLS.
        // Only a proxy on this server or its own network is believed, and never about which site
        // was asked for: otherwise anyone could point a password link somewhere else.
        $middleware->trustProxies(
            at: ['127.0.0.1', '::1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', ...require dirname(__DIR__).'/config/cloudflare.php'],
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO,
        );
        $middleware->append(SecurityHeaders::class);
        $middleware->append(HideCopy::class);
        $middleware->append(RunSetupFirst::class);
        // Before anything that can fail, so "page not found" and the like are in the reader's language.
        // The choice of language is nothing secret, so its cookie is left readable this early.
        $middleware->append(SetLocale::class);
        $middleware->append(LowercaseEmail::class);
        $middleware->append(ApplyUpdates::class);
        $middleware->append(LoadCustomCode::class);
        $middleware->encryptCookies(except: ['locale', 'consent']);
        // A visitor on the site signs in on the site's own page; the admin keeps its own.
        $middleware->redirectGuestsTo(fn (Request $request) => url($request->is('admin', 'admin/*') ? '/admin/login' : '/login'));
        $middleware->web(append: \App\Http\Middleware\CheckCaptcha::class);
        // A changed password signs the account out everywhere else.
        $middleware->authenticateSessions();
        // Again once the session is read, so the language kept with an account counts.
        $middleware->web(append: [\App\Http\Middleware\ShowAs::class, SetLocale::class, HandleInertiaRequests::class, PreviewDesign::class, SweepPayments::class, \App\Http\Middleware\PublishDue::class, \App\Http\Middleware\SmallerPicturesInPages::class]);
        // Signed in already: from the admin's sign-in to the admin, from the site's pages to their account.
        $middleware->redirectUsersTo(fn (Request $request) => $request->is('admin/*') ? ($request->user()?->can('staff') ? '/admin' : '/') : '/account');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // An error from the site's own code turns that code off.
        $exceptions->report(fn (Throwable $e) => App\Services\Custom::blame($e));

        // A public form left open past the session's life keeps what was typed and asks again.
        $exceptions->respond(function ($response, $e, $request) {
            // The framework's one-line answers to the screens are English unless asked for.
            if ($response instanceof JsonResponse && is_string($message = $response->getData(true)['message'] ?? null)) {
                $response->setData(['message' => __($message)] + $response->getData(true));
            }

            // An address of the site this one replaced leads to what took its place.
            if ($response->getStatusCode() === 404 && $request->isMethod('get') && ! $request->is('admin', 'admin/*', 'api/*') && ! config('cms.needs_setup')
                && $to = rescue(fn () => App\Services\OldAddress::for($request->path()), null, false)) {
                return redirect()->away($to, 301);
            }

            return $response->getStatusCode() === 419 && $request->is('form/*')
                ? back()->withInput($request->except('_token'))->withErrors(['form' => __('This page was open for a long time. Please send it again.')])
                : $response;
        });
    })->create();
