<?php

namespace App\Support;

use App\Models\Setting;
use App\Services\CopyMode;

class Statistics
{
    /** A Google Analytics measurement number, such as G-ABC123XYZ0. */
    public static function number(): ?string
    {
        return Setting::group('statistics')['number'] ?? null;
    }

    /**
     * Whether this visit is counted. Not on a test site, not for staff, and never on a page
     * whose address is itself the key to it (an order, a link sent by email).
     */
    public static function counts(): bool
    {
        return filled(self::number())
            && ! CopyMode::on()
            && ! request()->user()?->can('staff')
            && ! request()->is('order/*', 'register/confirm/*')
            && ! request()->hasAny(['signature', 'token']);
    }
}
