<?php

namespace App\Support;

use App\Models\Setting;

/** What the site lets its readers do with one another. All off until the owner turns it on. */
class Community
{
    public static function comments(): bool
    {
        return ! empty(Setting::group('community')['comments']);
    }

    /** Whether someone with no account may comment. */
    public static function guests(): bool
    {
        return ! empty(Setting::group('community')['guests']);
    }

    public static function directory(): bool
    {
        return ! empty(Setting::group('community')['directory']);
    }
}
