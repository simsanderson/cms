<?php

namespace App\Support;

use App\Models\Setting;

/** The cookie notice, where the site shows one. */
class Consent
{
    /** @return array{text: string, link: ?string}|null */
    public static function notice(): ?array
    {
        $kept = Setting::group('cookies');

        if (empty($kept['on'])) {
            return null;
        }

        return ['text' => $kept['text'] ?? '' ?: __('This site can use cookies to count visits. Only what is needed to work is used unless you agree.'), 'link' => $kept['link'] ?? null];
    }

    /** Whether counting and advertising code may load for this visitor. */
    public static function given(): bool
    {
        return self::notice() === null || request()->cookie('consent') === 'all';
    }
}
