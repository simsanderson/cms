<?php

namespace App\Services;

use App\Support\Own;
use App\Support\SafeAddress;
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
    public static function after(Form $form, FormEntry $entry, ?string $language = null): void
    {
        $language ??= app()->getLocale();

        defer(function () use ($form, $entry, $language) {
            foreach (['tell', 'reply', 'second', 'forward'] as $step) {
                // The sender is answered in the language they were reading; staff are told in the site's.
                app()->setLocale($step === 'reply' && isset(Languages::all()[$language]) ? $language : Languages::site());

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

        $body = function () use ($entry) {
            $lines = collect($entry->answers)->map(fn ($answer) => Own::t($answer['label']).': '.$answer['value']);

            if ($entry->payment) {
                $lines->prepend(__('Payment: :amount :currency (:status)', [
                    'amount' => $entry->payment['amount'], 'currency' => $entry->payment['currency'], 'status' => $entry->paymentLabel(),
                ]));
            }

            return Str::limit($lines->implode("\n"), 600);
        };

        app(Notifier::class)->send($users, fn () => __('New entry: :form', ['form' => Own::t($form->name)]), $body,
            url("/admin/forms/{$form->id}/entries"), $addresses, 'form');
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
            fn () => Mail::to($to)->send(new SiteNotice(Own::t($reply['subject']), Own::t($reply['message']))), 3600);
    }

    /**
     * A message to another address the form asks for, such as a pastor or a parent. It may
     * name the sender: {key} stands for a short answer, stripped of anything that could be a link.
     */
    public function second(Form $form, FormEntry $entry): void
    {
        $second = $form->automations['second'] ?? null;
        $to = $second ? $this->answer($entry, $second['field']) : '';

        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $short = collect($form->fields)->where('type', 'text')->pluck('key');
        $filled = fn (string $text) => preg_replace_callback('/\{([a-z0-9_]{1,40})\}/', fn (array $found) => $short->contains($found[1])
            ? trim(mb_substr(preg_replace('~[^\pL\pN \'’&,()-]+~u', ' ', $this->answer($entry, $found[1])), 0, 60))
            : $found[0], $text);

        RateLimiter::attempt('form-reply:'.sha1(mb_strtolower($to)), 3,
            fn () => Mail::to($to)->send(new SiteNotice($filled(Own::t($second['subject'])), $filled(Own::t($second['message'])))), 3600);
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
        $address = SafeAddress::public((string) $host);

        if ($address === null) {
            return;
        }

        $body = json_encode([
            'form' => $form->slug,
            'entry' => $entry->id,
            'sent_at' => $entry->created_at->toIso8601String(),
            'answers' => \App\Support\Uploads::without($entry->answers),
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
