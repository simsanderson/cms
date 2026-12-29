<?php

namespace App\Services\Newsletter;

use App\Models\Newsletter;
use App\Models\Setting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Constant Contact, through its V3 API. The owner registers an application there and signs in. */
class ConstantContact implements EmailService
{
    private const SIGN_IN = 'https://authz.constantcontact.com/oauth2/default/v1';

    private const API = 'https://api.cc.email/v3';

    public function name(): string
    {
        return 'Constant Contact';
    }

    public function hasKey(): bool
    {
        $saved = Setting::group('constant_contact');

        return filled($saved['key'] ?? null) && filled($saved['secret'] ?? null);
    }

    public function connected(): bool
    {
        return $this->hasKey() && filled(Setting::group('constant_contact')['refresh'] ?? null);
    }

    public function signInUrl(string $returnTo, string $state): string
    {
        return self::SIGN_IN.'/authorize?'.http_build_query([
            'client_id' => Setting::group('constant_contact')['key'] ?? '', 'redirect_uri' => $returnTo, 'response_type' => 'code',
            'scope' => 'account_read contact_data campaign_data offline_access', 'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function connect(string $code, string $returnTo): void
    {
        $this->token(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $returnTo]);
    }

    public function disconnect(): void
    {
        $saved = Setting::group('constant_contact');
        Setting::saveGroup('constant_contact', ['key' => $saved['key'] ?? '', 'secret' => $saved['secret'] ?? '']);
    }

    public function lists(): array
    {
        return collect($this->call('get', '/contact_lists', ['limit' => 1000])->json('lists', []))->pluck('name', 'list_id')->all();
    }

    public function senders(): array
    {
        return collect($this->call('get', '/account/emails')->json())->where('confirm_status', 'CONFIRMED')->pluck('email_address')->values()->all();
    }

    public function subscribe(string $email, ?string $name, string $list): void
    {
        $this->call('post', '/contacts/sign_up_form', array_filter(['email_address' => $email, 'first_name' => mb_substr((string) $name, 0, 50)]) + ['list_memberships' => [$list]]);
    }

    public function deliver(Newsletter $newsletter, string $list, string $from, string $fromName): void
    {
        $email = [
            'format_type' => 5, 'from_email' => $from, 'reply_to_email' => $from, 'from_name' => $fromName,
            'subject' => $newsletter->subject, 'html_content' => $newsletter->html(),
        ];

        if (! $newsletter->remote_id) {
            // Their names for emails must not repeat.
            $made = $this->call('post', '/emails', ['name' => mb_substr($newsletter->subject, 0, 50).' #'.$newsletter->id.' '.now()->format('YmdHis'), 'email_campaign_activities' => [$email]]);
            $activity = collect($made->json('campaign_activities', []))->firstWhere('role', 'primary_email')['campaign_activity_id'] ?? null;

            if (! $activity) {
                throw new RuntimeException(__(':service did not accept the email.', ['service' => $this->name()]));
            }

            $newsletter->forceFill(['remote_id' => $activity])->save();
        }

        $this->call('put', "/emails/activities/{$newsletter->remote_id}", $email + ['contact_list_ids' => [$list]]);
        // A zero means now.
        $this->call('post', "/emails/activities/{$newsletter->remote_id}/schedules", ['scheduled_date' => $newsletter->send_at?->isFuture() ? $newsletter->send_at->utc()->format('Y-m-d\TH:i:s.000\Z') : '0']);
    }

    private function call(string $method, string $path, array $data = []): Response
    {
        try {
            return $this->client()->{$method}(self::API.$path, $data)->throw();
        } catch (RequestException $e) {
            report($e);
            $said = $e->response->json('0.error_message') ?? $e->response->json('error_message');

            throw new RuntimeException(__(':service refused this: :reason', ['service' => $this->name(), 'reason' => $said ?: $e->response->status()]));
        } catch (ConnectionException $e) {
            throw new RuntimeException(__(':service could not be reached. Try again shortly.', ['service' => $this->name()]));
        }
    }

    private function client(): PendingRequest
    {
        // One refresh at a time: each gives a new refresh token.
        return Cache::lock('constant-contact-token', 30)->block(20, function () {
            $saved = Setting::group('constant_contact');

            if (($saved['expires'] ?? 0) < time() + 60) {
                if (empty($saved['refresh'])) {
                    throw new RuntimeException(__('Connect :service again under Settings, Newsletter.', ['service' => $this->name()]));
                }

                $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $saved['refresh']]);
                $saved = Setting::group('constant_contact');
            }

            return Http::withToken($saved['access'])->acceptJson()->timeout(20);
        });
    }

    private function token(array $data): void
    {
        $saved = Setting::group('constant_contact');

        try {
            $got = Http::withBasicAuth($saved['key'] ?? '', $saved['secret'] ?? '')->asForm()->acceptJson()->timeout(20)->post(self::SIGN_IN.'/token', $data);
        } catch (ConnectionException $e) {
            throw new RuntimeException(__(':service could not be reached. Try again shortly.', ['service' => $this->name()]));
        }

        if (! $got->successful() || ! $got->json('access_token')) {
            throw new RuntimeException(__('Connect :service again under Settings, Newsletter.', ['service' => $this->name()]));
        }

        Setting::saveGroup('constant_contact', [
            'access' => $got->json('access_token'), 'refresh' => $got->json('refresh_token') ?? $saved['refresh'] ?? null,
            'expires' => time() + (int) $got->json('expires_in', 3600),
        ] + $saved);
    }
}
