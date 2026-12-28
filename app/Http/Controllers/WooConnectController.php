<?php

namespace App\Http\Controllers;

use App\Models\ShopKey;
use App\Support\Woo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;
use Throwable;

/**
 * The page a shipping service sends the owner to, to be let in (WooCommerce's /wc-auth).
 * Only Pirate Ship is answered: a link to here from anyone else must get no keys.
 */
class WooConnectController extends Controller
{
    private const TRUSTED = 'pirateship.com';

    public function show(Request $request)
    {
        // Reached straight from signing in, which asks in its own way for a whole page.
        if ($request->header('X-Inertia')) {
            return Inertia::location($request->fullUrl());
        }

        Woo::record('GET', 'wc-auth/v1/authorize (return: '.parse_url((string) $request->query('return_url'), PHP_URL_HOST).', keys to: '.parse_url((string) $request->query('callback_url'), PHP_URL_HOST).')', 200);

        return view('woo.authorize', ['asked' => $this->asked($request)]);
    }

    public function approve(Request $request)
    {
        $asked = $this->asked($request);
        abort_if($asked === null, 422);
        $back = fn (int $success) => redirect()->away($asked['return_url'].(str_contains($asked['return_url'], '?') ? '&' : '?').http_build_query(['success' => $success, 'user_id' => $asked['user_id']]));

        if (! $request->boolean('yes')) {
            return $back(0);
        }

        [$made, $key, $secret] = ShopKey::make($asked['app_name']);

        try {
            Http::timeout(20)->withoutRedirecting()->post($asked['callback_url'], [
                'key_id' => $made->id, 'user_id' => is_numeric($asked['user_id']) ? (int) $asked['user_id'] : $asked['user_id'],
                'consumer_key' => $key, 'consumer_secret' => $secret, 'key_permissions' => 'read_write',
            ])->throw();
        } catch (Throwable $e) {
            report($e);
            $made->delete();

            return $back(0);
        }

        return $back(1);
    }

    /** @return ?array{app_name: string, user_id: string, return_url: string, callback_url: string} nothing when it is not to be trusted */
    private function asked(Request $request): ?array
    {
        $asked = array_map(fn ($name) => (string) $request->input($name), array_combine($names = ['app_name', 'user_id', 'return_url', 'callback_url'], $names));

        foreach (['return_url', 'callback_url'] as $name) {
            $host = strtolower((string) parse_url($asked[$name], PHP_URL_HOST));

            if (parse_url($asked[$name], PHP_URL_SCHEME) !== 'https' || ($host !== self::TRUSTED && ! str_ends_with($host, '.'.self::TRUSTED))) {
                return null;
            }
        }

        return $asked['app_name'] === '' ? null : $asked;
    }
}
