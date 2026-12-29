<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use RuntimeException;
use Throwable;

/**
 * The site's own code, in the custom folder, which updates never write. It runs on the public
 * side only, so the admin always opens and can undo it; if it fails there it is turned off.
 */
class Custom
{
    /** What may be in the folder. */
    private const ALLOWED = '~^custom/(views/[a-z0-9_\-/]+\.blade\.php|routes\.php|boot\.php|site\.css|site\.js)$~';

    /** Set for the visit once the folder is in use. */
    private static bool $loaded = false;

    public static function path(string $path = ''): string
    {
        return config('cms.custom_path').($path === '' ? '' : "/$path");
    }

    public static function exists(): bool
    {
        return is_dir(self::path());
    }

    /** Why it is turned off, or null while it is on. */
    public static function off(): ?string
    {
        return is_file($flag = self::path('off')) ? (string) file_get_contents($flag) : null;
    }

    public static function turnOff(string $why): void
    {
        if (self::exists()) {
            file_put_contents(self::path('off'), mb_substr($why, 0, 2000));
        }
    }

    public static function turnOn(): void
    {
        if (is_file($flag = self::path('off'))) {
            unlink($flag);
        }
    }

    public static function load(): void
    {
        self::$loaded = false;

        if (! self::exists() || self::off() !== null) {
            return;
        }

        self::$loaded = true;

        try {
            if (is_dir($views = self::path('views'))) {
                View::getFinder()->prependLocation($views);
            }

            if (is_file($boot = self::path('boot.php'))) {
                require_once $boot;
            }

            // Under /custom/, so that nothing of the site's own can be taken over.
            if (is_file($routes = self::path('routes.php'))) {
                Route::middleware('web')->prefix('custom')->group($routes);
            }
        } catch (Throwable $e) {
            report($e);
            self::fail($e->getMessage());
        }

        // A fatal error gets past the catch above.
        register_shutdown_function(function () {
            $last = error_get_last();

            if ($last && in_array($last['type'], [E_ERROR, E_PARSE, E_COMPILE_ERROR], true) && self::ours($last['file'].' '.$last['message'])) {
                self::turnOff($last['message']);
            }
        });
    }

    /** Called with every reported error: one from this folder turns it off. */
    public static function blame(Throwable $e): void
    {
        for ($one = $e; $one; $one = $one->getPrevious()) {
            if (self::ours($one->getFile().' '.$one->getMessage())) {
                self::fail($one->getMessage());

                return;
            }
        }
    }

    public static function css(): string
    {
        return self::$loaded ? str_ireplace('</style', '<\/style', self::read('site.css')) : '';
    }

    public static function js(): string
    {
        return self::$loaded ? str_ireplace('</script', '<\/script', self::read('site.js')) : '';
    }

    /** Refuses a path outside what is allowed, and PHP that will not even parse. */
    public static function check(string $path, string $contents): void
    {
        if (! preg_match(self::ALLOWED, $path) || str_contains($path, '..')) {
            throw new RuntimeException(__('Only the site’s own files under custom/ can be written: views, routes.php, boot.php, site.css and site.js.'));
        }

        if (str_ends_with($path, '.php')) {
            try {
                token_get_all(str_ends_with($path, '.blade.php') ? Blade::compileString($contents) : $contents, TOKEN_PARSE);
            } catch (Throwable $e) {
                throw new RuntimeException(__('That code does not parse: :reason', ['reason' => $e->getMessage()]));
            }
        }
    }

    private static function read(string $file): string
    {
        return is_file($full = self::path($file)) ? (string) file_get_contents($full) : '';
    }

    private static function ours(string $text): bool
    {
        return str_contains(str_replace('\\', '/', $text), str_replace('\\', '/', self::path()).'/');
    }

    private static function fail(string $why): void
    {
        if (! self::exists() || self::off() !== null) {
            return;
        }

        self::turnOff($why);

        try {
            app(Notifier::class)->send(User::where('role', Role::Owner)->get(), fn () => __('The site’s own code was turned off'),
                fn () => __('It failed, so it was turned off to keep the site working: :reason', ['reason' => mb_substr($why, 0, 300)]), url('admin/companion'));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
