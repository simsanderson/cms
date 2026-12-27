<?php

namespace App\Support;

use App\Models\Setting;
use App\Services\PayPal;
use Illuminate\Support\Number;
use Throwable;

/** Prices are kept as whole numbers of the currency's smallest coin. */
class Money
{
    public static function currency(): string
    {
        try {
            return Setting::group('store')['currency'] ?? 'USD';
        } catch (Throwable) {
            return 'USD';
        }
    }

    /** How many of the smallest coin make one. */
    private static function each(): int
    {
        return 10 ** PayPal::decimals(self::currency());
    }

    public static function keep(int|float|string $typed): int
    {
        return (int) round((float) $typed * self::each());
    }

    /** As typed into a box: 12.50 */
    public static function typed(?int $kept): string
    {
        return $kept === null ? '' : number_format($kept / self::each(), PayPal::decimals(self::currency()), '.', '');
    }

    /** As shown to a reader, in their language. */
    public static function show(int $kept): string
    {
        // Not every host has the extension that writes money as each language does.
        if (! extension_loaded('intl')) {
            return self::currency().' '.self::typed($kept);
        }

        return Number::currency($kept / self::each(), in: self::currency(), locale: app()->getLocale());
    }
}
