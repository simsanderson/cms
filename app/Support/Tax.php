<?php

namespace App\Support;

use App\Models\Setting;
use App\Services\TaxFiles;

/**
 * The sales tax this site charges, from rates it has written down. Each rate is for a country,
 * and may be for one state of it and for postal codes that start a certain way; the closest
 * one is used. A state whose own files are kept here is looked up in them, unless a rate is
 * written for the postal code. Where nothing fits, none is charged.
 */
class Tax
{
    /** @return list<array{country: string, region: string, postcode: string, rate: float}> */
    public static function rates(): array
    {
        return Setting::group('store')['tax_rates'] ?? [];
    }

    public static function name(): string
    {
        return Setting::group('store')['tax_name'] ?? '' ?: 'Sales tax';
    }

    public static function onShipping(): bool
    {
        return (bool) (Setting::group('store')['tax_shipping'] ?? false);
    }

    /** @param array{country?: ?string, region?: ?string, postcode?: ?string}|null $address */
    public static function rate(?array $address): float
    {
        $country = (string) ($address['country'] ?? '');
        $region = Regions::code($country, $address['region'] ?? null);
        $postcode = self::plain($address['postcode'] ?? null);
        $best = null;
        $closeness = -1;
        $byCode = false;

        foreach (self::rates() as $one) {
            if ($one['country'] !== $country || ($one['region'] !== '' && $one['region'] !== $region)
                || ($one['postcode'] !== '' && ! str_starts_with($postcode, $one['postcode']))) {
                continue;
            }

            // A longer start of a postal code is closer than a state, and a state than a country.
            $score = strlen($one['postcode']) * 2 + ($one['region'] !== '' ? 1 : 0);

            if ($score > $closeness) {
                [$best, $closeness, $byCode] = [(float) $one['rate'], $score, $one['postcode'] !== ''];
            }
        }

        if (! $byCode && TaxFiles::covers($country, $region) && preg_match('/^(\d{5})(\d{4})?$/', $postcode, $zip)) {
            $best = TaxFiles::rate($region, $zip[1], $zip[2] ?? $address['zip4'] ?? null) ?? $best;
        }

        return $best ?? 0.0;
    }

    /** Whether any tax is charged at all, so that the buyer has to say where they are. */
    public static function charged(): bool
    {
        return self::rates() !== [] || TaxFiles::states() !== [];
    }

    public static function on(int $kept, float $rate): int
    {
        return (int) round($kept * $rate / 100);
    }

    private static function plain(?string $postcode): string
    {
        return mb_strtoupper(str_replace([' ', '-'], '', (string) $postcode));
    }

    /**
     * Rates as typed, one on each line: country, state, start of postal code, percent. A state or
     * postal code may be left empty. Commas or tabs, so lines can be pasted from a spreadsheet.
     *
     * @return array{0: list<array{country: string, region: string, postcode: string, rate: float}>, 1: list<int>} the rates, and the lines that could not be read
     */
    public static function parse(?string $typed): array
    {
        $rates = $wrong = [];

        foreach (preg_split('/\R/', (string) $typed) as $i => $line) {
            if (trim($line) === '') {
                continue;
            }

            $parts = array_map(trim(...), preg_split('/[,\t]/', $line));
            $country = mb_strtoupper($parts[0]);
            $rate = rtrim($parts[3] ?? '', '% ');

            if (count($parts) !== 4 || ! Countries::has($country) || ! is_numeric($rate) || $rate < 0 || $rate > 50) {
                $wrong[] = $i + 1;

                continue;
            }

            $region = Regions::code($country, $parts[1]);

            if ($region !== '' && Regions::known($country) && ! Regions::exists($country, $region)) {
                $wrong[] = $i + 1;

                continue;
            }

            $rates[] = ['country' => $country, 'region' => $region, 'postcode' => self::plain($parts[2]), 'rate' => (float) $rate];
        }

        return [$rates, $wrong];
    }

    public static function written(): string
    {
        return implode("\n", array_map(fn (array $one) => implode(', ', [$one['country'], $one['region'], $one['postcode'], $one['rate']]), self::rates()));
    }
}
