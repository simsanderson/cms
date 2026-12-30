<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Setting;
use App\Support\Shipping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * USPS's own prices for a parcel, within the United States and to other countries
 * (developers.usps.com, Domestic and International Prices 3.0), and the last four digits of
 * a ZIP code (Addresses 3.0). Only these are asked for; labels are bought elsewhere.
 */
class Usps
{
    private const BASE = 'https://apis.usps.com';

    /** The most USPS takes, in ounces. */
    private const HEAVIEST = 1120;

    public const SERVICES = [
        'USPS_GROUND_ADVANTAGE' => 'USPS Ground Advantage',
        'PRIORITY_MAIL' => 'USPS Priority Mail',
        'MEDIA_MAIL' => 'USPS Media Mail',
    ];

    public const ABROAD = [
        'FIRST-CLASS_PACKAGE_INTERNATIONAL_SERVICE' => 'USPS First-Class Package International',
        'PRIORITY_MAIL_INTERNATIONAL' => 'USPS Priority Mail International',
        'PRIORITY_MAIL_EXPRESS_INTERNATIONAL' => 'USPS Priority Mail Express International',
    ];

    /** Where USPS carries at its prices for home. */
    private const HOME = ['US', 'PR', 'GU', 'VI', 'AS', 'MP'];

    /** The most a first class package abroad may weigh, in ounces. */
    private const LIGHT = 64;

    /** Box sizes in inches and the weight of the packing in ounces, until the site says. */
    public const BOX = ['length' => 9.0, 'width' => 6.0, 'height' => 2.0, 'packing' => 4.0];

    /** @return array{origin: string, services: list<string>, abroad: list<string>, length: float, width: float, height: float, packing: float} */
    public static function options(): array
    {
        return (Setting::group('store')['usps'] ?? []) + ['origin' => '', 'services' => [], 'abroad' => []] + self::BOX;
    }

    /** With no way of sending of the site's own, USPS's price is the only one, and it needs a weight. */
    public static function needsWeight(): bool
    {
        return (self::options()['services'] !== [] || self::options()['abroad'] !== []) && Shipping::methods() === [];
    }

    /** Something to be sent that has a choice, or itself, with no weight. */
    public static function weightless(Product $product): bool
    {
        return $product->kind === 'physical' && ($product->variants->isEmpty()
            ? ! (float) $product->weight
            : $product->variants->reject->digital->contains(fn ($one) => ! (float) ($one->weight ?? $product->weight)));
    }

    public function configured(): bool
    {
        $keys = Setting::group('usps');

        return filled($keys['client_id'] ?? null) && filled($keys['secret'] ?? null);
    }

    /** Whether prices can be asked for at all. */
    public function on(): bool
    {
        $options = self::options();

        return ($options['services'] !== [] || $options['abroad'] !== []) && $options['origin'] !== '' && $this->configured();
    }

    public static function home(string $country): bool
    {
        return in_array($country, self::HOME, true);
    }

    /** Whether a price can be asked for to this country. */
    public function reaches(string $country): bool
    {
        return $country !== '' && $this->on() && self::options()[self::home($country) ? 'services' : 'abroad'] !== [];
    }

    /** The last four digits of an address's ZIP code, which say which city and county tax it. */
    public function plus4(string $line, string $city, string $state, string $zip): ?string
    {
        if (! $this->configured() || trim($line) === '') {
            return null;
        }

        $asked = ['streetAddress' => trim($line), 'city' => trim($city), 'state' => $state, 'ZIPCode' => substr($zip, 0, 5)];

        try {
            return Cache::remember('usps-plus4:'.sha1(implode('|', $asked)), now()->addDay(), fn () => (string) Http::withToken($this->token())
                ->acceptJson()->timeout(10)->get(self::BASE.'/addresses/v3/address', $asked)->throw()->json('address.ZIPPlus4')) ?: null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Throws when the keys are wrong or USPS cannot be reached. */
    public function token(): string
    {
        $keys = Setting::group('usps');
        $key = 'usps-token:'.sha1(($keys['client_id'] ?? '').($keys['secret'] ?? ''));

        if ($token = Cache::get($key)) {
            return $token;
        }

        $reply = Http::timeout(10)->post(self::BASE.'/oauth2/v3/token', [
            'client_id' => $keys['client_id'] ?? '', 'client_secret' => $keys['secret'] ?? '', 'grant_type' => 'client_credentials',
        ])->throw();

        // USPS says tokens run out without saying in what measure, so one is kept only a while.
        Cache::put($key, $reply->json('access_token'), 1800);

        return $reply->json('access_token');
    }

    /** What USPS's machines take: no more than 25 lb, 22 by 18 by 15 inches, and no smaller than 6 by 3 by a quarter. */
    private static function machinable(float $pounds, array $box): bool
    {
        $sides = [(float) $box['length'], (float) $box['width'], (float) $box['height']];
        rsort($sides);

        return $pounds <= 25 && $sides[0] <= 22 && $sides[1] <= 18 && $sides[2] <= 15 && $sides[0] >= 6 && $sides[1] >= 3 && $sides[2] >= 0.25;
    }

    /** One parcel's price in dollars. Kept for half a day, as USPS allows few questions an hour. */
    public function price(string $service, string $from, string $to, float $ounces, string $country = 'US'): float
    {
        $box = self::options();
        $pounds = round(max(1, $ounces) / 16, 4);
        $key = 'usps-price:'.sha1(implode('|', [$service, $from, $to, $country, $pounds, $box['length'], $box['width'], $box['height']]));

        if (($price = Cache::get($key)) !== null) {
            return $price;
        }

        $abroad = ! self::home($country);
        $price = Http::withToken($this->token())->acceptJson()->timeout(10)->post(self::BASE.($abroad ? '/international-prices' : '/prices').'/v3/base-rates/search', array_filter([
            'originZIPCode' => $from,
            'destinationZIPCode' => $abroad ? null : $to,
            'destinationCountryCode' => $abroad ? $country : null,
            'foreignPostalCode' => $abroad ? mb_substr($to, 0, 11) : null,
            'weight' => $pounds,
            'length' => $box['length'],
            'width' => $box['width'],
            'height' => $box['height'],
            'mailClass' => $service,
            'processingCategory' => self::machinable($pounds, $box) ? 'MACHINABLE' : 'NONSTANDARD',
            'destinationEntryFacilityType' => 'NONE',
            'rateIndicator' => 'SP',
            'priceType' => $service === 'MEDIA_MAIL' ? 'RETAIL' : 'COMMERCIAL',
            'mailingDate' => now()->toDateString(),
        ], fn ($value) => $value !== null && $value !== ''))->throw()->json('totalBasePrice');

        if (! is_numeric($price) || $price <= 0) {
            throw new RuntimeException('USPS gave no price.');
        }

        Cache::put($key, (float) $price, now()->addHours(12));

        return (float) $price;
    }

    /**
     * What each chosen service costs for these goods. None when it cannot be worked out: a
     * weight is missing, an address at home has no ZIP code, or USPS did not answer.
     *
     * @param  iterable<object{kind: string, weight: mixed, media_mail: bool, quantity: int}>  $items
     * @return list<array{name: string, dollars: float}>
     */
    public function rates(iterable $items, ?string $zip, string $country = 'US'): array
    {
        $options = self::options();
        $home = self::home($country);
        $zip = $home ? substr(preg_replace('/\D/', '', (string) $zip), 0, 5) : trim((string) $zip);
        $goods = collect($items)->where('kind', 'physical');

        if (! $this->reaches($country) || ($home && strlen($zip) !== 5) || $goods->isEmpty() || $goods->contains(fn ($item) => ! (float) $item->weight)) {
            return [];
        }

        $ounces = $options['packing'] + $goods->sum(fn ($item) => (float) $item->weight * $item->quantity);

        if ($ounces > self::HEAVIEST) {
            return [];
        }

        $rates = [];

        foreach ($options[$home ? 'services' : 'abroad'] as $service) {
            // Media Mail is only for books and the like.
            if ($service === 'MEDIA_MAIL' && $goods->contains(fn ($item) => ! $item->media_mail)) {
                continue;
            }

            if ($service === 'FIRST-CLASS_PACKAGE_INTERNATIONAL_SERVICE' && $ounces > self::LIGHT) {
                continue;
            }

            try {
                $rates[] = ['name' => (self::SERVICES + self::ABROAD)[$service], 'dollars' => $this->price($service, $options['origin'], $zip, $ounces, $country)];
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $rates;
    }
}
