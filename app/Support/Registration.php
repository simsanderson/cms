<?php

namespace App\Support;

use App\Models\Setting;

/** Whether visitors may make their own accounts on this site. Off until someone turns it on. */
class Registration
{
    public const MODES = ['closed', 'open', 'approval'];

    public static function mode(): string
    {
        return Setting::group('accounts')['registration'] ?? 'closed';
    }

    public static function allowed(): bool
    {
        return self::mode() !== 'closed';
    }
}
