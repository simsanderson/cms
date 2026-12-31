<?php

namespace App\Support;

use App\Models\Setting;
use Carbon\CarbonImmutable;

/** The calendar day where the site is, for dates that carry no time: terms, last days, registers. */
class Today
{
    public static function zone(): string
    {
        return (Setting::group('site')['timezone'] ?? null) ?: config('app.timezone');
    }

    /** As the dates kept in the database are: midnight, so the two compare by day. */
    public static function date(): CarbonImmutable
    {
        return CarbonImmutable::parse(now(self::zone())->toDateString());
    }
}
