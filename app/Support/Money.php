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
    private static function each(?string $currency = null): int
    {
        return 10 ** PayPal::decimals($currency ?? self::currency());
    }

    public static function keep(int|float|string $typed, ?string $currency = null): int
    {
        return (int) round((float) $typed * self::each($currency));
    }

    /** As typed into a box: 12.50 */
    public static function typed(?int $kept, ?string $currency = null): string
    {
        $currency ??= self::currency();

        return $kept === null ? '' : number_format($kept / self::each($currency), PayPal::decimals($currency), '.', '');
    }

    /** As shown to a reader, in their language. */
    public static function show(int $kept, ?string $currency = null): string
    {
        $currency ??= self::currency();

        // Not every host has the extension that writes money as each language does.
        if (! extension_loaded('intl')) {
            return $currency.' '.self::typed($kept, $currency);
        }

        return Number::currency($kept / self::each($currency), in: $currency, locale: app()->getLocale());
    }
}
