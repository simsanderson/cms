<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\ConnectedSite;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Signing in once: the site you are on vouches for you, server to server, and the other site
 * hands back a one-time address. The other site's owner has to allow it, it only ever opens
 * an account that already exists there with the same email, and never one that ranks higher
 * than the role you hold here.
 */
class OneSignIn
{
    public const SECONDS = 180;

    private const RANK = ['member' => 0, 'writer' => 1, 'instructor' => 2, 'editor' => 3, 'admin' => 4, 'owner' => 5];

    /** Admins and owners may enter anyone at or below them; a job like bursar needs one of them, or the same job. */
    private static function mayEnter(Role $held, User $user): bool
    {
        if (in_array($held, [Role::Owner, Role::Admin], true)) {
            return self::rank($user->role) <= self::rank($held);
        }

        if (($user->also ?? []) !== []) {
            return false;
        }

        return $user->role === $held || (isset(self::RANK[$user->role->value]) && self::rank($user->role) < self::rank($held));
    }

    private static function rank(Role $role): int
    {
        return self::RANK[$role->value] ?? 2;
    }

    public function __construct(private SiteConnector $connector) {}

    /** Where to send the browser to reach that site signed in, or its sign-in page if it will not. */
    public function address(ConnectedSite $site, User $user): string
    {
        try {
            $url = $this->connector->to($site)->post('/api/sign-in', ['email' => $user->email, 'role' => $user->role->value, 'id' => $user->id])->json('url');
        } catch (Throwable $e) {
            report($e);
            $url = null;
        }

        // Only ever somewhere on that site.
        return is_string($url) && self::isOn($url, $site->url) ? $url : $site->url.'/admin';
    }

    /** The same site, whether either address was written with www or without. */
    private static function isOn(string $url, string $site): bool
    {
        $at = fn (string $address) => [
            parse_url($address, PHP_URL_SCHEME), preg_replace('/^www\./', '', strtolower((string) parse_url($address, PHP_URL_HOST))),
            parse_url($address, PHP_URL_PORT), parse_url($address, PHP_URL_USER),
        ];

        return $at($url) === $at($site) && str_contains((string) parse_url($url, PHP_URL_PATH), '/admin/enter/');
    }

    /** The other side: a one-time address for this person, or null. */
    public function issue(ConnectedSite $from, string $email, Role $held, int $remoteUser): ?string
    {
        if (! $from->may_sign_in) {
            return null;
        }

        $user = User::where('email', $email)->whereNull('pending')->first();

        if (! $user || ! $user->role->isStaff() || ! self::mayEnter($held, $user)) {
            return null;
        }

        DB::table('sign_in_tickets')->where('expires_at', '<', now())->delete();
        $ticket = Str::random(48);
        DB::table('sign_in_tickets')->insert([
            'hash' => SiteConnector::hash($ticket), 'user_id' => $user->id,
            'connected_site_id' => $from->id, 'remote_user' => $remoteUser, 'expires_at' => now()->addSeconds(self::SECONDS),
        ]);

        return SiteConnector::normalizeUrl(config('app.url')).'/admin/enter/'.$ticket;
    }

    /** @return array{user: User, site: ConnectedSite, remote: int}|null who a pass is for, without spending it */
    public function look(string $ticket): ?array
    {
        $row = DB::table('sign_in_tickets')->where('hash', SiteConnector::hash($ticket))->where('expires_at', '>=', now())->first();
        $site = $row ? ConnectedSite::where('id', $row->connected_site_id)->where('may_sign_in', true)->first() : null;
        $user = $site ? User::whereNull('pending')->find($row->user_id) : null;

        return $user ? ['user' => $user, 'site' => $site, 'remote' => (int) $row->remote_user] : null;
    }

    /** Spends a pass. Null if it was used, has run out, or signing in from there was switched off. */
    public function redeem(string $ticket): ?array
    {
        $found = $this->look($ticket);

        // Deleting is what spends it, so two requests cannot both use one.
        if (! $found || DB::table('sign_in_tickets')->where('hash', SiteConnector::hash($ticket))->delete() !== 1) {
            return null;
        }

        return $found;
    }

    public function linked(ConnectedSite $site, int $remoteUser, User $user): bool
    {
        // A site not yet updated does not say which account is asking, so it is never linked.
        return $remoteUser > 0 && DB::table('sign_in_links')->where(['connected_site_id' => $site->id, 'remote_user' => $remoteUser, 'user_id' => $user->id])->exists();
    }

    public function link(int $siteId, int $remoteUser, int $userId): void
    {
        DB::table('sign_in_links')->updateOrInsert(['connected_site_id' => $siteId, 'remote_user' => $remoteUser, 'user_id' => $userId], ['updated_at' => now()]);
    }
}
