<?php

namespace App\Services;

use App\Mail\SiteNotice;
use App\Models\Form;
use App\Models\FormEntry;
use App\Models\User;
use App\Support\Languages;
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
        $addresses = $form->automations['also'] ?? [];

        // Some answers go to particular people or addresses as well.
        foreach ($form->automations['routes'] ?? [] as $route) {
            if (! $this->matches($form, $entry, $route)) {
                continue;
            }

            if ($route['user'] ?? null) {
                $ids[] = $route['user'];
            } else {
                $addresses[] = $route['email'];
            }
        }

        $addresses = array_values(array_unique($addresses));

        $users = User::whereIn('id', $ids)->get()->filter(fn (User $user) => Gate::forUser($user)->allows('content'));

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

    /** @param  array<string, mixed>  $route */
    private function matches(Form $form, FormEntry $entry, array $route): bool
    {
        $given = mb_strtolower(trim($this->answer($entry, $route['field'])));
        $wanted = [$route['value']];

        // A tick box is kept as Yes or No in the sender's language.
        if ((collect($form->fields)->firstWhere('key', $route['field'])['type'] ?? null) === 'checkbox') {
            $wanted = array_map(fn (string $language) => __($route['value'], [], $language), array_keys(Languages::all()));
        }

        foreach ($wanted as $value) {
            $value = mb_strtolower(trim($value));

            if (($route['match'] ?? 'is') === 'contains' ? str_contains($given, $value) : $given === $value) {
                return true;
            }
        }

        return false;
    }

    private function answer(FormEntry $entry, string $key): string
    {
        return (string) (collect($entry->answers)->firstWhere('key', $key)['value'] ?? '');
    }
}
