<?php

namespace App\Services;

use App\Support\SiteUrl;
use App\Models\PushSubscription;
use App\Enums\Role;
use App\Models\Setting;
use App\Models\User;
use GuzzleHttp\Client;
use Illuminate\Support\Collection;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;
use Throwable;

/** Web push to browsers and installed apps, signed with this site's own key pair. */
class Push
{
    /** The services browsers hand out addresses for. The server posts to nothing else. */
    private const SERVICES = ['fcm.googleapis.com', 'android.googleapis.com', 'push.services.mozilla.com', 'push.apple.com', 'notify.windows.com'];

    public static function allowed(string $endpoint): bool
    {
        $host = (string) parse_url($endpoint, PHP_URL_HOST);

        if (parse_url($endpoint, PHP_URL_SCHEME) !== 'https') {
            return false;
        }

        foreach (self::SERVICES as $service) {
            if ($host === $service || str_ends_with($host, ".$service")) {
                return true;
            }
        }

        return false;
    }

    /** The key browsers subscribe with, made on first use. Null if this server cannot make one. */
    public function publicKey(): ?string
    {
        return $this->keys()['publicKey'] ?? null;
    }

    /** @return array{publicKey?: string, privateKey?: string} */
    private function keys(): array
    {
        try {
            $keys = Setting::group('push');

            if ($keys === []) {
                Setting::saveGroup('push', $keys = VAPID::createVapidKeys());
            }

            return $keys;
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    /** How many the last delivery was refused. */
    protected int $refused = 0;

    /**
     * Sends to every device these people agreed on. Devices that have gone away are forgotten.
     *
     * @return int how many devices the push service took it for
     */
    public function send(Collection $userIds, string $title, string $body, ?string $url = null): int
    {
        // A copy being worked on reaches nobody but its staff.
        if (CopyMode::on()) {
            $userIds = User::whereIn('id', $userIds)->where('role', '!=', Role::Member->value)->pluck('id');
        }

        $subscriptions = PushSubscription::whereIn('user_id', $userIds)->get();

        if ($subscriptions->isEmpty()) {
            return 0;
        }

        $this->refused = 0;

        $gone = $this->deliver($subscriptions, json_encode([
            // A push holds about 4000 bytes, so a long notice is cut; the email has all of it.
            'title' => self::cut($title, 200), 'body' => self::cut($body, 1500),
            'url' => SiteUrl::own($url ?? url('/')), 'open' => __('Open'), // Held to this site's own address, like the link.
            'icon' => SiteUrl::own(AppIcon::url('icon-192.png')), 'badge' => SiteUrl::own(AppIcon::url('badge.png')),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        PushSubscription::whereIn('endpoint_hash', array_map(fn (string $endpoint) => hash('sha256', $endpoint), $gone))->delete();

        return $subscriptions->count() - count($gone) - $this->refused;
    }

    private static function cut(string $text, int $bytes): string
    {
        return strlen($text) > $bytes ? mb_strcut($text, 0, $bytes).'…' : $text;
    }

    /** @return list<string> addresses the push service says no longer exist */
    protected function deliver(Collection $subscriptions, string $payload): array
    {
        $site = config('app.url');

        $webPush = new WebPush(
            ['VAPID' => $this->keys() + ['subject' => str_starts_with($site, 'https://') ? $site : 'mailto:'.config('mail.from.address')]],
            client: new Client(['timeout' => 10, 'allow_redirects' => false]),
        );

        foreach ($subscriptions as $subscription) {
            $webPush->queueNotification(Subscription::create([
                'endpoint' => $subscription->endpoint,
                'keys' => ['p256dh' => $subscription->public_key, 'auth' => $subscription->auth_token],
                'contentEncoding' => 'aes128gcm',
            ]), $payload);
        }

        $gone = [];

        foreach ($webPush->flush() as $report) {
            if ($report->isSubscriptionExpired()) {
                $gone[] = $report->getEndpoint();
            } elseif (! $report->isSuccess()) {
                $this->refused++;
                report(new \RuntimeException('Push refused: '.$report->getReason()));
            }
        }

        return $gone;
    }
}
