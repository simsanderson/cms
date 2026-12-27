<?php

namespace App\Services;

use App\Support\SafeAddress;
use App\Models\ConnectedSite;
use App\Models\PairingCode;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Connecting is mutual: each side gets its own secret for calling the other,
 * so either site can be the one you sign in to.
 */
class SiteConnector
{
    public const CODE_MINUTES = 15;

    public function issueCode(): string
    {
        PairingCode::where('expires_at', '<', now())->delete();

        $code = Str::upper(Str::random(20));
        PairingCode::create(['code_hash' => self::hash($code), 'expires_at' => now()->addMinutes(self::CODE_MINUTES)]);

        return $code;
    }

    /** This site asks another site to connect, using a code that site issued. */
    public function connect(string $url, string $code): ConnectedSite
    {
        $url = self::normalizeUrl($url);
        $tokenForThem = Str::random(64);

        $response = Http::acceptJson()->timeout(15)->withoutRedirecting()->post("$url/api/connect", [
            'code' => trim($code),
            'name' => config('app.name'),
            'url' => self::normalizeUrl(config('app.url')),
            'token' => $tokenForThem,
        ]);

        if ($response->status() === 422 && is_string($response->json('message'))) {
            throw new RuntimeException($response->json('message'));
        }

        if (! $response->successful() || ! is_string($response->json('token')) || ! is_string($response->json('name'))) {
            throw new RuntimeException(__('The other site refused the connection. Check the address, and get a new code if it is older than :minutes minutes.', ['minutes' => self::CODE_MINUTES]));
        }

        return ConnectedSite::updateOrCreate(['url' => $url], [
            'name' => $response->json('name'),
            'outbound_token' => $response->json('token'),
            'inbound_token_hash' => self::hash($tokenForThem),
            'last_seen_at' => now(),
        ]);
    }

    /** The other side of connect(): returns the token the caller must use with us, or null. */
    public function accept(string $code, string $name, string $url, string $tokenForUs): ?string
    {
        return DB::transaction(function () use ($code, $name, $url, $tokenForUs) {
            // Deleting first makes the code single use, even with two requests at once.
            $used = PairingCode::where('code_hash', self::hash($code))->where('expires_at', '>=', now())->delete();

            if ($used !== 1) {
                return null;
            }

            $url = self::normalizeUrl($url);

            // Never the place of a site already trusted: the owner disconnects that one first.
            if (ConnectedSite::where('url', $url)->exists()) {
                throw new InvalidArgumentException(__('This site already has a connection with that address. Disconnect it there first.'));
            }

            // What the caller claims as its address is somewhere this server will call.
            $host = (string) parse_url($url, PHP_URL_HOST);
            if (! app()->environment('local', 'testing') && (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) || gethostbynamel($host)) && SafeAddress::public($host) === null) {
                throw new InvalidArgumentException(__('That address cannot be used.'));
            }

            $tokenForThem = Str::random(64);

            ConnectedSite::create(['url' => $url,
                'name' => $name,
                'outbound_token' => $tokenForUs,
                'inbound_token_hash' => self::hash($tokenForThem),
                'last_seen_at' => now(),
            ]);

            return $tokenForThem;
        });
    }

    public function check(ConnectedSite $site): bool
    {
        try {
            $ok = $this->to($site)->get('/api/site')->successful();
        } catch (\Illuminate\Http\Client\ConnectionException) {
            $ok = false;
        }

        if ($ok) {
            $site->update(['last_seen_at' => now()]);
        }

        return $ok;
    }

    /** Every call to a connected site goes through here, so it always says who is acting. */
    public function to(ConnectedSite $site): PendingRequest
    {
        $request = Http::acceptJson()->timeout(10)->withoutRedirecting()
            ->baseUrl($site->url)->withToken($site->outbound_token);

        $user = auth()->user();

        return $user ? $request->withHeaders(['X-Cms-Actor' => rawurlencode("{$user->name} <{$user->email}>")]) : $request;
    }

    public static function normalizeUrl(string $url): string
    {
        $url = rtrim(trim($url), '/');
        $schemes = app()->environment('local', 'testing') ? ['https', 'http'] : ['https'];

        if (! filter_var($url, FILTER_VALIDATE_URL) || ! in_array(parse_url($url, PHP_URL_SCHEME), $schemes, true)) {
            throw new InvalidArgumentException(__('Enter the full address of the site, starting with https://'));
        }

        return $url;
    }

    public static function hash(string $secret): string
    {
        return hash('sha256', trim($secret));
    }
}
