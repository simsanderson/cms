<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * USPS's own prices for a parcel within the United States (developers.usps.com, Domestic
 * Prices 3.0). Only prices are asked for; labels are bought elsewhere.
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

    /** Box sizes in inches and the weight of the packing in ounces, until the site says. */
    public const BOX = ['length' => 9.0, 'width' => 6.0, 'height' => 2.0, 'packing' => 4.0];

    /** @return array{origin: string, services: list<string>, length: float, width: float, height: float, packing: float} */
    public static function options(): array
    {
        return (Setting::group('store')['usps'] ?? []) + ['origin' => '', 'services' => []] + self::BOX;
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

        return $options['services'] !== [] && $options['origin'] !== '' && $this->configured();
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

    /** One parcel's price in dollars. Kept for half a day, as USPS allows few questions an hour. */
    public function price(string $service, string $from, string $to, float $ounces): float
    {
        $box = self::options();
        $pounds = round(max(1, $ounces) / 16, 4);
        $key = 'usps-price:'.sha1(implode('|', [$service, $from, $to, $pounds, $box['length'], $box['width'], $box['height']]));

        if (($price = Cache::get($key)) !== null) {
            return $price;
        }

        $price = Http::withToken($this->token())->acceptJson()->timeout(10)->post(self::BASE.'/prices/v3/base-rates/search', [
            'originZIPCode' => $from,
            'destinationZIPCode' => $to,
            'weight' => $pounds,
            'length' => $box['length'],
            'width' => $box['width'],
            'height' => $box['height'],
            'mailClass' => $service,
            'processingCategory' => 'MACHINABLE',
            'destinationEntryFacilityType' => 'NONE',
            'rateIndicator' => 'SP',
            'priceType' => $service === 'MEDIA_MAIL' ? 'RETAIL' : 'COMMERCIAL',
            'mailingDate' => now()->toDateString(),
        ])->throw()->json('totalBasePrice');

        if (! is_numeric($price) || $price <= 0) {
            throw new RuntimeException('USPS gave no price.');
        }

        Cache::put($key, (float) $price, now()->addHours(12));

        return (float) $price;
    }

    /**
     * What each chosen service costs for these goods. None when it cannot be worked out: a
     * weight is missing, the address has no ZIP code, or USPS did not answer.
     *
     * @param  iterable<object{kind: string, weight: mixed, media_mail: bool, quantity: int}>  $items
     * @return list<array{name: string, dollars: float}>
     */
    public function rates(iterable $items, ?string $zip): array
    {
        $options = self::options();
        $zip = substr(preg_replace('/\D/', '', (string) $zip), 0, 5);
        $goods = collect($items)->where('kind', 'physical');

        if (! $this->on() || strlen($zip) !== 5 || $goods->isEmpty() || $goods->contains(fn ($item) => ! (float) $item->weight)) {
            return [];
        }

        $ounces = $options['packing'] + $goods->sum(fn ($item) => (float) $item->weight * $item->quantity);

        if ($ounces > self::HEAVIEST) {
            return [];
        }

        $rates = [];

        foreach ($options['services'] as $service) {
            // Media Mail is only for books and the like.
            if ($service === 'MEDIA_MAIL' && $goods->contains(fn ($item) => ! $item->media_mail)) {
                continue;
            }

            try {
                $rates[] = ['name' => self::SERVICES[$service], 'dollars' => $this->price($service, $options['origin'], $zip, $ounces)];
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $rates;
    }
}
