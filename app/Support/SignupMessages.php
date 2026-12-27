<?php

namespace App\Support;

/** What a sign-up is told. The site may word each message itself; an empty one keeps ours. */
class SignupMessages
{
    public const KEYS = ['confirm', 'waiting', 'ready', 'approved', 'declined'];

    public static function default(string $key): string
    {
        return match ($key) {
            'confirm' => __('Open this to finish making your account at :site. The link works for one day. If you did not ask for it, ignore this email.'),
            'waiting' => __('Your email is confirmed. Someone here will look at your account, and we will email you when it is approved.'),
            'ready' => __('Your account is ready.'),
            'approved' => __('You can now sign in at :site.'),
            'declined' => __('We could not approve your account at :site.'),
        };
    }

    /** As worded, with nothing filled in yet. */
    public static function wording(string $key): string
    {
        $own = Registration::settings()['messages'][$key] ?? '';

        return filled($own) ? Own::t($own) : self::default($key);
    }

    /**
     * The site's wording in the reader's language, or ours. The confirmation goes to an address
     * nobody has proved is theirs, so it is only ever given the site's name to fill in.
     *
     * @param  array<string, ?string>  $with
     */
    public static function get(string $key, array $with = []): string
    {
        $text = self::wording($key);
        // A place nothing is known for is left empty, never shown as :name.
        $with += $key === 'confirm' ? [] : ['name' => '', 'number' => ''];
        $fill = [':site' => (string) config('app.name')];

        foreach ($with as $name => $value) {
            $fill[":{$name}"] = (string) $value;
        }

        return strtr($text, $fill);
    }
}
