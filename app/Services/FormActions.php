<?php

namespace App\Services;

use App\Mail\SiteNotice;
use App\Models\Form;
use App\Models\FormEntry;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/** What happens when an entry comes in: people are told, the sender answered, other services sent it. */
class FormActions
{
    /** After the visitor has their answer, so a slow mail server never keeps them waiting. */
    public static function after(Form $form, FormEntry $entry): void
    {
        defer(function () use ($form, $entry) {
            // In the site's own language, not whichever the visitor was reading.
            app()->setLocale(config('app.fallback_locale'));

            foreach (['tell', 'reply', 'forward'] as $step) {
                try {
                    app(self::class)->{$step}($form, $entry);
                } catch (Throwable $e) {
                    report($e);
                }
            }
        });
    }

    public function tell(Form $form, FormEntry $entry): void
    {
        $ids = $form->notify;

        // Some answers go to particular people as well.
        foreach ($form->automations['routes'] ?? [] as $route) {
            if ($this->answer($entry, $route['field']) === $route['value']) {
                $ids[] = $route['user'];
            }
        }

        $users = User::whereIn('id', $ids)->get()->filter(fn (User $user) => Gate::forUser($user)->allows('content'));

        $addresses = $form->automations['also'] ?? [];

        if ($users->isEmpty() && $addresses === []) {
            return;
        }

        $lines = collect($entry->answers)->map(fn ($answer) => $answer['label'].': '.$answer['value']);

        if ($entry->payment) {
            $lines->prepend(__('Payment: :amount :currency (:status)', [
                'amount' => $entry->payment['amount'], 'currency' => $entry->payment['currency'], 'status' => $entry->paymentLabel(),
            ]));
        }

        app(Notifier::class)->send($users, __('New entry: :form', ['form' => $form->name]), Str::limit($lines->implode("\n"), 600), url("/admin/forms/{$form->id}/entries"), $addresses);
    }

    /**
     * An answer back to the sender. Anyone can type any address into a form, so the wording is
     * fixed (nothing they typed goes in it) and one address gets only a few an hour.
     */
    public function reply(Form $form, FormEntry $entry): void
    {
        $reply = $form->automations['reply'] ?? null;
        $to = $reply ? $this->answer($entry, $reply['field']) : '';

        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        RateLimiter::attempt('form-reply:'.sha1(mb_strtolower($to)), 3,
            fn () => Mail::to($to)->send(new SiteNotice($reply['subject'], $reply['message'])), 3600);
    }

    /** Sends the entry to another service, signed so it can tell the call is from here. */
    public function forward(Form $form, FormEntry $entry): void
    {
        $hook = $form->automations['webhook'] ?? null;

        if (! $hook) {
            return;
        }

        $host = parse_url($hook['url'], PHP_URL_HOST);
        $port = parse_url($hook['url'], PHP_URL_PORT) ?: 443;
        $address = self::publicAddress((string) $host);

        if ($address === null) {
            return;
        }

        $body = json_encode([
            'form' => $form->slug,
            'entry' => $entry->id,
            'sent_at' => $entry->created_at->toIso8601String(),
            'answers' => $entry->answers,
            'payment' => $entry->payment,
        ]);

        Http::timeout(10)->withoutRedirecting()
            // Held to the address just checked, so the name cannot point somewhere else meanwhile.
            ->withOptions(['curl' => [CURLOPT_RESOLVE => ["$host:$port:$address"]]])
            ->withHeaders(['X-Form-Signature' => 'sha256='.hash_hmac('sha256', $body, $hook['secret'])])
            ->withBody($body, 'application/json')
            ->post($hook['url'])
            ->throw();
    }

    /** The address a name leads to, or nothing if it leads inside this server or its network. */
    public static function publicAddress(string $host): ?string
    {
        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);

        foreach ($addresses as $address) {
            if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return null;
            }
        }

        return $addresses[0] ?? null;
    }

    private function answer(FormEntry $entry, string $key): string
    {
        return (string) (collect($entry->answers)->firstWhere('key', $key)['value'] ?? '');
    }
}
